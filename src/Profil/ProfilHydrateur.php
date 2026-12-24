<?php

declare(strict_types=1);

namespace App\Profil;

/** Remplit un profil à partir du tableau structuré renvoyé par l'IA (voir SchemasProfil::profil()). */
final class ProfilHydrateur
{
    /** @param array<mixed> $donnees */
    public function appliquer(Profil $profil, array $donnees): void
    {
        $identite = is_array($donnees['identite'] ?? null) ? $donnees['identite'] : [];
        $profil->setNomComplet(Normalisation::chaine($identite['nom'] ?? null));
        $profil->setEmail(Normalisation::chaine($identite['email'] ?? null));
        $profil->setTelephone(Normalisation::chaine($identite['telephone'] ?? null));
        $profil->setVille(Normalisation::chaine($identite['ville'] ?? null));
        $profil->setTitre(Normalisation::chaine($identite['titre'] ?? $donnees['titre'] ?? null));
        $profil->setResume(Normalisation::chaine($donnees['resume'] ?? null));
        $profil->setCompetences(Normalisation::liste($donnees['competences'] ?? [], Normalisation::PAR_VIRGULE));
        $profil->setFormations(Normalisation::enregistrements($donnees['formations'] ?? [], ['intitule', 'etablissement', 'annee']));
        $profil->setLangues(Normalisation::enregistrements($donnees['langues'] ?? [], ['langue', 'niveau']));
        $profil->setLiens(Normalisation::enregistrements($donnees['liens'] ?? [], ['libelle', 'url']));
        $this->remplacerExperiences($profil, is_array($donnees['experiences'] ?? null) ? $donnees['experiences'] : []);
    }

    /** @param array<mixed> $experiences */
    private function remplacerExperiences(Profil $profil, array $experiences): void
    {
        $profil->getExperiences()->clear();
        foreach ($experiences as $donnees) {
            if (is_array($donnees)) {
                $profil->addExperience($this->creerExperience($donnees));
            }
        }
    }

    /** @param array<mixed> $donnees */
    private function creerExperience(array $donnees): Experience
    {
        $experience = new Experience();
        $experience->setPoste(Normalisation::chaine($donnees['poste'] ?? null));
        $experience->setEntreprise(Normalisation::chaine($donnees['entreprise'] ?? null));
        $experience->setDebut(Normalisation::chaine($donnees['debut'] ?? null));
        $experience->setFin(Normalisation::chaine($donnees['fin'] ?? null));
        $experience->setPerimetre(Normalisation::chaine($donnees['perimetre'] ?? null));
        $experience->setResultats(Normalisation::liste($donnees['resultats'] ?? []));
        $experience->setTechnologies(Normalisation::liste($donnees['technologies'] ?? [], Normalisation::PAR_VIRGULE));

        return $experience;
    }
}
