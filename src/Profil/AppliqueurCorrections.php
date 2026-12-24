<?php

declare(strict_types=1);

namespace App\Profil;

/**
 * Applique au profil les corrections renvoyées par l'IA après une réponse de l'utilisateur.
 * Seuls les champs connus sont acceptés ; les listes s'enrichissent, les textes sont remplacés.
 */
final class AppliqueurCorrections
{
    private const TEXTES_EXPERIENCE = ['poste', 'entreprise', 'debut', 'fin', 'perimetre'];
    private const LISTES_EXPERIENCE = ['resultats' => Normalisation::PAR_LIGNE, 'technologies' => Normalisation::PAR_VIRGULE];
    private const TEXTES_PROFIL = ['titre', 'resume', 'ville'];

    /**
     * @param list<mixed> $corrections éléments {champ, valeur}
     *
     * @return int nombre de champs modifiés
     */
    public function appliquer(Profil $profil, ?Experience $experience, array $corrections): int
    {
        $modifies = 0;
        foreach ($corrections as $correction) {
            $champ = is_array($correction) ? Normalisation::chaine($correction['champ'] ?? null) : null;
            if (null === $champ) {
                continue;
            }
            $valeur = $correction['valeur'] ?? null;
            $modifies += (int) (null !== $experience
                ? $this->corrigerExperience($experience, $champ, $valeur)
                : $this->corrigerProfil($profil, $champ, $valeur));
        }

        return $modifies;
    }

    private function corrigerExperience(Experience $experience, string $champ, mixed $valeur): bool
    {
        if (in_array($champ, self::TEXTES_EXPERIENCE, true)) {
            return $this->remplacer([$experience, 'set'.ucfirst($champ)], $valeur);
        }
        if (isset(self::LISTES_EXPERIENCE[$champ])) {
            $existants = 'resultats' === $champ ? $experience->getResultats() : $experience->getTechnologies();
            $fusion = Normalisation::fusionner($existants, is_string($valeur) ? Normalisation::liste($valeur, self::LISTES_EXPERIENCE[$champ]) : $valeur);
            $changement = $fusion !== $existants;
            'resultats' === $champ ? $experience->setResultats($fusion) : $experience->setTechnologies($fusion);

            return $changement;
        }

        return false;
    }

    private function corrigerProfil(Profil $profil, string $champ, mixed $valeur): bool
    {
        if (in_array($champ, self::TEXTES_PROFIL, true)) {
            return $this->remplacer([$profil, 'set'.ucfirst($champ)], $valeur);
        }
        if ('competences' === $champ) {
            $fusion = Normalisation::fusionner($profil->getCompetences(), is_string($valeur) ? Normalisation::liste($valeur, Normalisation::PAR_VIRGULE) : $valeur);
            $changement = $fusion !== $profil->getCompetences();
            $profil->setCompetences($fusion);

            return $changement;
        }
        if ('langues' === $champ) {
            return $this->ajouterEnregistrements($valeur, ['langue', 'niveau'], $profil->getLangues(), $profil->setLangues(...));
        }
        if ('formations' === $champ) {
            return $this->ajouterEnregistrements($valeur, ['intitule', 'etablissement', 'annee'], $profil->getFormations(), $profil->setFormations(...));
        }

        return false;
    }

    /** @param callable(?string): void $setter */
    private function remplacer(callable $setter, mixed $valeur): bool
    {
        $texte = Normalisation::chaine($valeur);
        if (null === $texte) {
            return false;
        }
        $setter($texte);

        return true;
    }

    /**
     * @param list<string>                          $cles
     * @param list<array<string, string>>           $existants
     * @param callable(list<array<string, string>>): void $setter
     */
    private function ajouterEnregistrements(mixed $valeur, array $cles, array $existants, callable $setter): bool
    {
        $nouveaux = Normalisation::enregistrements($valeur, $cles);
        $fusion = array_values(array_unique([...$existants, ...$nouveaux], SORT_REGULAR));
        $setter($fusion);

        return count($fusion) !== count($existants);
    }
}
