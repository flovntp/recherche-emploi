<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use App\Offre\Offre;
use App\Profil\ProfilExporteur;
use App\Profil\StockProfil;
use App\Recherche\Recherche;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Concordance calculée par l'IA : un appel par lot de 5 offres au plus, pour les offres sans analyse. L'analyse est
 * propre à l'offre (elle compare l'offre au profil), donc partagée par toutes les recherches. Sans fournisseur ni profil,
 * elle ne fait rien ; une erreur de l'IA est journalisée et l'offre reste « non calculée ».
 */
#[AsAlias(EvaluateurConcordance::class)]
final class EvaluateurConcordanceIa implements EvaluateurConcordance
{
    public const TAILLE_LOT = 5;
    /** Toute l'annonce gardée, même collée à la main : le profil recherché est souvent à la fin. */
    public const TEXTE_ANNONCE_MAX = Offre::TEXTE_AJOUT_MAX;

    public function __construct(
        private readonly RegistreFournisseurs $fournisseurs,
        private readonly StockProfil $profil,
        private readonly ProfilExporteur $exporteur,
        private readonly AnalyseConcordanceRepository $analyses,
        private readonly LecteurAnalyses $lecteur,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function evaluer(Recherche $recherche, array $offres): void
    {
        $dejaFaites = $this->analyses->parOffres($offres);
        $manquantes = array_values(array_filter($offres, static fn (Offre $o): bool => null !== $o->getId() && !isset($dejaFaites[$o->getId()])));
        if ([] === $manquantes) {
            return;
        }
        try {
            $contexte = $this->contexte();
        } catch (ErreurFournisseur) {
            return; // pas de fournisseur ou pas de profil : rien à calculer
        }
        foreach (array_chunk($manquantes, self::TAILLE_LOT) as $lot) {
            try {
                $this->analyserLot($contexte, $lot);
            } catch (ErreurFournisseur $e) {
                $this->logger->warning('Concordance non calculée pour {nombre} offre(s) : {message}', ['nombre' => count($lot), 'message' => $e->getMessage()]);

                return; // le fournisseur est en panne : inutile d'insister avec les lots suivants
            }
        }
    }

    public function score(Recherche $recherche, Offre $offre): ?int
    {
        return $this->analyses->pourOffre($offre)?->getScore();
    }

    /**
     * Recalcule tout de suite l'analyse de cette offre (action du bouton « Calculer »), qu'elle existe ou non.
     *
     * @throws ErreurFournisseur sans fournisseur, sans profil ou si l'IA échoue : le message est destiné à l'utilisateur
     */
    public function recalculer(Offre $offre): AnalyseConcordance
    {
        $this->analyserLot($this->contexte(), [$offre]);

        return $this->analyses->pourOffre($offre) ?? throw ErreurFournisseur::reponseInvalide('l\'offre est absente de la réponse');
    }

    /** @throws ErreurFournisseur */
    private function contexte(): ContexteAnalyse
    {
        $profil = $this->profil->charger();
        if ($profil->estVide()) {
            throw new ErreurFournisseur('Votre profil est vide : déposez votre CV dans « Profil » avant de calculer une concordance.');
        }
        $fournisseur = $this->fournisseurs->actif();
        if (!$fournisseur->disponible()) {
            throw new ErreurFournisseur(sprintf('%s n\'est pas disponible : vérifiez-le dans les Réglages.', $fournisseur->nom()));
        }
        $exporte = $this->exporteur->exporter($profil);

        return new ContexteAnalyse($fournisseur, $exporte, hash('sha256', json_encode($exporte, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
    }

    /**
     * @param list<Offre> $lot
     *
     * @throws ErreurFournisseur
     */
    private function analyserLot(ContexteAnalyse $contexte, array $lot): void
    {
        $prompt = PromptsConcordance::analyse($contexte->profil, array_map($this->exporterOffre(...), $lot));
        $reponse = $contexte->fournisseur->demander($prompt, PromptsConcordance::schema());
        $lues = $this->lecteur->lire($reponse, array_map(static fn (Offre $o): int => (int) $o->getId(), $lot));
        $maintenant = $this->horloge->now();
        foreach ($lot as $offre) {
            $lue = $lues[$offre->getId()] ?? null;
            if (null === $lue) {
                continue;
            }
            $analyse = $this->analyses->pourOffre($offre) ?? new AnalyseConcordance($offre, $maintenant);
            $analyse->remplacer($lue['score'], $lue['correspondances'], $lue['manques'], $lue['competences'], $contexte->empreinteProfil, $maintenant, $lue['resume']);
            $this->em->persist($analyse);
        }
        $this->em->flush();
    }

    /** @return array<string, mixed> */
    private function exporterOffre(Offre $offre): array
    {
        $annonce = $offre->getTexteComplet() ?? strip_tags((string) $offre->getDescription());
        $annonce = trim((string) preg_replace('/\s+/u', ' ', $annonce));

        return [
            'id' => $offre->getId(),
            'intitule' => $offre->getIntitule(),
            'entreprise' => $offre->getEntreprise(),
            'lieu' => $offre->getLieuAffiche(),
            'contrat' => $offre->getContrat(),
            'salaire' => $offre->getSalaireTexte(),
            'description' => mb_substr($annonce, 0, self::TEXTE_ANNONCE_MAX),
            'extrait_seulement' => null === $offre->getTexteComplet(),
        ];
    }
}
