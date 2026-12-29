<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\OffreDejaSuivie;
use App\Mcp\ErreurMcp;
use App\Mcp\Preparation\ChampsCandidature;
use App\Mcp\Proposition\Action;
use App\Offre\Offre;
use App\Offre\OffreRepository;

/** Applique les éléments « candidature.* » et « echange.* » par MiseAJourCandidature, le point d'entrée unique du suivi. */
class ApplicateurCandidature implements ApplicateurAction
{
    public function __construct(
        private readonly MiseAJourCandidature $miseAJour,
        private readonly CandidatureRepository $candidatures,
        private readonly OffreRepository $offres,
    ) {
    }

    public function supporte(string $action): bool
    {
        return str_starts_with($action, 'candidature.') || str_starts_with($action, 'echange.');
    }

    public function appliquer(string $action, array $donnees): string
    {
        try {
            return match ($action) {
                Action::CANDIDATURE_CREER => $this->creer($donnees),
                Action::CANDIDATURE_MODIFIER => $this->modifier($donnees),
                Action::ECHANGE_AJOUTER => $this->ajouterEchange($donnees),
                default => throw new ErreurMcp(sprintf('Action de suivi inconnue : %s.', $action)),
            };
        } catch (OffreDejaSuivie $e) {
            throw new ErreurMcp($e->getMessage());
        }
    }

    /** @param array<string, mixed> $donnees */
    private function creer(array $donnees): string
    {
        $formulaire = new DonneesCandidature();
        ChampsCandidature::appliquer($formulaire, (array) ($donnees['champs'] ?? []));
        $candidature = $this->miseAJour->creer($formulaire, $this->offre($donnees['offre_id'] ?? null));

        return sprintf('Candidature ajoutée au suivi : %s — %s (n°%d).', $candidature->getEntreprise(), $candidature->getIntitule(), (int) $candidature->getId());
    }

    /** @param array<string, mixed> $donnees */
    private function modifier(array $donnees): string
    {
        $candidature = $this->candidature($donnees);
        $formulaire = DonneesCandidature::depuis($candidature);
        $champs = (array) ($donnees['champs'] ?? []);
        // Une proposition déposée avant que l'offre soit liée ne contourne pas le verrou.
        ChampsCandidature::refuserVerrouilles($candidature, $champs);
        ChampsCandidature::appliquer($formulaire, $champs);
        $this->miseAJour->modifier($candidature, $formulaire);

        return sprintf('Candidature n°%d mise à jour.', (int) $candidature->getId());
    }

    /** @param array<string, mixed> $donnees */
    private function ajouterEchange(array $donnees): string
    {
        $candidature = $this->candidature($donnees);
        $this->miseAJour->ajouterEchange($candidature, (string) ($donnees['texte'] ?? ''));

        return sprintf('Échange noté sur la candidature n°%d.', (int) $candidature->getId());
    }

    /** @param array<string, mixed> $donnees */
    private function candidature(array $donnees): Candidature
    {
        return $this->candidatures->find((int) ($donnees['id'] ?? 0)) ?? throw new ErreurMcp('Cette candidature n\'existe plus.');
    }

    private function offre(mixed $id): ?Offre
    {
        if (null === $id) {
            return null;
        }
        $offre = $this->offres->find((int) $id) ?? throw new ErreurMcp('L\'offre liée n\'existe plus.');
        if (null !== $this->candidatures->trouverPourOffre($offre)) {
            throw new ErreurMcp('Cette offre est déjà suivie par une autre candidature.');
        }

        return $offre;
    }
}
