<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Mcp\ErreurMcp;
use App\Mcp\Preparation\ChampsExperience;
use App\Mcp\Preparation\ChampsProfil;
use App\Mcp\Proposition\Action;
use App\Profil\Experience;
use App\Profil\Profil;
use App\Profil\StockProfil;

/** Applique au profil les éléments de proposition « profil.* », par le stock du profil. */
class ApplicateurProfil implements ApplicateurAction
{
    public function __construct(private readonly StockProfil $stock)
    {
    }

    public function supporte(string $action): bool
    {
        return str_starts_with($action, 'profil.');
    }

    public function appliquer(string $action, array $donnees): string
    {
        $profil = $this->stock->charger();
        $message = match ($action) {
            Action::PROFIL_IDENTITE => $this->identite($profil, $donnees),
            Action::PROFIL_ACCROCHE => $this->accroche($profil, $donnees),
            Action::PROFIL_COMPETENCES => $this->competences($profil, $donnees),
            Action::PROFIL_LANGUES => $this->langues($profil, $donnees),
            Action::PROFIL_FORMATIONS => $this->formations($profil, $donnees),
            Action::PROFIL_EXPERIENCE_AJOUTER => $this->ajouterExperience($profil, $donnees),
            Action::PROFIL_EXPERIENCE_MODIFIER => $this->modifierExperience($profil, $donnees),
            default => throw new ErreurMcp(sprintf('Action de profil inconnue : %s.', $action)),
        };
        $this->stock->enregistrer();

        return $message;
    }

    /** @param array<string, mixed> $donnees */
    private function identite(Profil $profil, array $donnees): string
    {
        ChampsProfil::appliquerIdentite($profil, (array) ($donnees['champs'] ?? []));

        return 'Identité du profil mise à jour.';
    }

    /** @param array<string, mixed> $donnees */
    private function accroche(Profil $profil, array $donnees): string
    {
        $profil->setResume((string) ($donnees['accroche'] ?? ''));

        return 'Accroche du profil mise à jour.';
    }

    /** @param array<string, mixed> $donnees */
    private function competences(Profil $profil, array $donnees): string
    {
        $profil->setCompetences(ChampsProfil::competences($profil->getCompetences(), (array) ($donnees['ajouter'] ?? []), (array) ($donnees['retirer'] ?? [])));

        return 'Compétences du profil mises à jour.';
    }

    /** @param array<string, mixed> $donnees */
    private function langues(Profil $profil, array $donnees): string
    {
        $profil->setLangues((array) ($donnees['lignes'] ?? []));

        return 'Langues du profil mises à jour.';
    }

    /** @param array<string, mixed> $donnees */
    private function formations(Profil $profil, array $donnees): string
    {
        $profil->setFormations((array) ($donnees['lignes'] ?? []));

        return 'Formations du profil mises à jour.';
    }

    /** @param array<string, mixed> $donnees */
    private function ajouterExperience(Profil $profil, array $donnees): string
    {
        $experience = new Experience();
        ChampsExperience::appliquer($experience, (array) ($donnees['champs'] ?? []));
        $profil->addExperience($experience);

        return 'Expérience ajoutée au profil : '.$experience->libelle().'.';
    }

    /** @param array<string, mixed> $donnees */
    private function modifierExperience(Profil $profil, array $donnees): string
    {
        foreach ($profil->getExperiences() as $experience) {
            if ($experience->getId() === ($donnees['id'] ?? null)) {
                ChampsExperience::appliquer($experience, (array) ($donnees['champs'] ?? []));

                return 'Expérience modifiée : '.$experience->libelle().'.';
            }
        }

        throw new ErreurMcp(sprintf('L\'expérience n°%s n\'existe plus dans le profil.', (string) ($donnees['id'] ?? '?')));
    }
}
