<?php

declare(strict_types=1);

namespace App\Profil;

/** Représente un profil en tableau (envoyé aux prompts) ; les expériences sont numérotées à partir de 0. */
final class ProfilExporteur
{
    /** @return array<string, mixed> */
    public function exporter(Profil $profil): array
    {
        return [
            'identite' => [
                'nom' => $profil->getNomComplet(),
                'titre' => $profil->getTitre(),
                'ville' => $profil->getVille(),
            ],
            'resume' => $profil->getResume(),
            'experiences' => array_map($this->experience(...), array_values($profil->getExperiences()->toArray())),
            'competences' => $profil->getCompetences(),
            'formations' => $profil->getFormations(),
            'langues' => $profil->getLangues(),
        ];
    }

    /** @return array<string, mixed> */
    public function experience(Experience $experience): array
    {
        return [
            'poste' => $experience->getPoste(),
            'entreprise' => $experience->getEntreprise(),
            'debut' => $experience->getDebut(),
            'fin' => $experience->getFin(),
            'perimetre' => $experience->getPerimetre(),
            'resultats' => $experience->getResultats(),
            'technologies' => $experience->getTechnologies(),
        ];
    }
}
