<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Reglages\StockReglages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Seul point d'entrée pour créer ou modifier une candidature : formulaire, ajout depuis Postuler ou les favoris, et plus tard la mise à jour par l'IA.
 * Il tient l'historique (une ligne par changement de statut) et la relance prévue.
 */
class MiseAJourCandidature
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockReglages $reglages,
        private readonly ClockInterface $horloge,
        private readonly RattacheurAnnonce $annonces,
    ) {
    }

    /** @throws OffreDejaSuivie l'annonce collée est celle d'une offre déjà suivie */
    public function creer(DonneesCandidature $donnees, ?Offre $offre = null, ?VarianteCv $variante = null): Candidature
    {
        if (null === $offre) {
            $this->annonces->verifier($donnees, null);
        }
        $maintenant = $this->horloge->now();
        $candidature = new Candidature((string) $donnees->entreprise, (string) $donnees->intitule, $donnees->statut, $maintenant);
        $candidature->lierOffre($offre, $variante);
        $this->appliquer($candidature, $donnees, null);
        $candidature->ajouterEchange(sprintf('Candidature ajoutée au suivi (statut : %s).', $donnees->statut->value), $maintenant);
        $this->annonces->rattacher($candidature, $donnees);
        $this->em->persist($candidature);
        $this->em->flush();

        return $candidature;
    }

    /** @throws OffreDejaSuivie avant toute modification de la candidature */
    public function modifier(Candidature $candidature, DonneesCandidature $donnees): void
    {
        $this->annonces->verifier($donnees, $candidature);
        $ancien = $candidature->getStatut();
        $this->appliquer($candidature, $donnees, $ancien);
        $this->annonces->rattacher($candidature, $donnees);
        if ($ancien !== $donnees->statut) {
            $candidature->ajouterEchange(sprintf('Statut : %s → %s.', $ancien->value, $donnees->statut->value), $this->horloge->now());
        }
        $candidature->toucher($this->horloge->now());
        $this->em->flush();
    }

    public function changerStatut(Candidature $candidature, StatutCandidature $statut): void
    {
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->statut = $statut;
        $this->modifier($candidature, $donnees);
    }

    public function ajouterEchange(Candidature $candidature, string $texte): void
    {
        $texte = trim($texte);
        if ('' === $texte) {
            throw new \InvalidArgumentException('Le texte de l\'échange est vide.');
        }
        $candidature->ajouterEchange($texte, $this->horloge->now());
        $this->em->flush();
    }

    public function joindreVariante(Candidature $candidature, VarianteCv $variante): void
    {
        $candidature->lierOffre($candidature->getOffre(), $variante);
        $candidature->ajouterEchange('CV adapté et lettre joints à la candidature.', $this->horloge->now());
        $this->em->flush();
    }

    public function supprimer(Candidature $candidature): void
    {
        $this->em->remove($candidature);
        $this->em->flush();
    }

    /** Applique les champs, la date d'envoi du jour au passage à Envoyée, puis la relance prévue. */
    private function appliquer(Candidature $candidature, DonneesCandidature $donnees, ?StatutCandidature $ancien): void
    {
        $aujourdhui = $this->horloge->now()->setTime(0, 0);
        $premierEnvoi = StatutCandidature::Envoyee === $donnees->statut && (null === $ancien || StatutCandidature::AEnvoyer === $ancien);
        if ($premierEnvoi && null === $donnees->dateEnvoi) {
            $donnees->dateEnvoi = $aujourdhui;
        }
        $candidature->decrire($donnees);
        $candidature->definirStatut($donnees->statut);
        $delai = $this->reglages->charger()->getRelanceJours();
        $candidature->definirRelance(PlanRelance::resoudre($donnees->statut, $donnees->dateEnvoi, $donnees->relancePrevue, $delai));
    }
}
