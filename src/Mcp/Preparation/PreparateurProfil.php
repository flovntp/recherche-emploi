<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\Action;
use App\Mcp\Proposition\ElementProposition;
use App\Profil\Experience;
use App\Profil\Normalisation;
use App\Profil\Profil;
use App\Profil\StockProfil;

/**
 * Transforme une demande de modification du profil en éléments de proposition, un par partie du profil touchée
 * (identité, accroche, compétences, langues, formations, expérience), chacun cochable. Ne modifie rien.
 */
class PreparateurProfil
{
    private const MAX_COMPETENCES = 100;
    private const MAX_LONGUEUR_COMPETENCE = 100;
    private const MAX_LIGNES = 30;
    private const MAX_LONGUEUR_CHAMP = 200;

    public function __construct(private readonly StockProfil $stock)
    {
    }

    /**
     * @param array<string, mixed> $demande champs de l'outil (null : non fourni)
     *
     * @return list<ElementProposition>
     *
     * @throws ErreurMcp
     */
    public function elements(array $demande): array
    {
        $profil = $this->stock->lire();
        $elements = array_values(array_filter([
            $this->identite($profil, $demande),
            $this->accroche($profil, $demande['accroche'] ?? null),
            $this->competences($profil, $demande),
            $this->enregistrements($profil->getLangues(), $demande['langues'] ?? null, ChampsProfil::LANGUES, Action::PROFIL_LANGUES, 'Langues', 'langues'),
            $this->enregistrements($profil->getFormations(), $demande['formations'] ?? null, ChampsProfil::FORMATIONS, Action::PROFIL_FORMATIONS, 'Formations', 'formations'),
            $this->experience($profil, $demande['experience'] ?? null),
        ]));
        if ([] === $elements) {
            throw new ErreurMcp('Aucun changement : indiquez au moins un champ à modifier, avec une valeur différente de celle du profil (lire_profil).');
        }

        return $elements;
    }

    /** @param array<string, mixed> $demande */
    private function identite(Profil $profil, array $demande): ?ElementProposition
    {
        $champs = [];
        $changements = [];
        foreach (ChampsProfil::IDENTITE as $champ => [$libelle, $max]) {
            $valeur = ChampsValides::texte(isset($demande[$champ]) ? (string) $demande[$champ] : null, $champ, $max);
            if (null === $valeur) {
                continue;
            }
            if ('email' === $champ && '' !== $valeur && false === filter_var($valeur, \FILTER_VALIDATE_EMAIL)) {
                throw new ErreurMcp(sprintf('« email » : adresse invalide « %s ».', $valeur));
            }
            $avant = ChampsProfil::valeurIdentite($profil, $champ);
            if ($valeur !== $avant) {
                $champs[$champ] = $valeur;
                $changements[] = ['champ' => $libelle, 'avant' => $avant, 'apres' => $valeur];
            }
        }

        return [] === $champs ? null : new ElementProposition(Action::PROFIL_IDENTITE, 'Modifier l\'identité du profil', ['champs' => $champs], $changements);
    }

    private function accroche(Profil $profil, mixed $valeur): ?ElementProposition
    {
        $accroche = ChampsValides::texte(is_scalar($valeur) ? (string) $valeur : null, 'accroche', ChampsProfil::ACCROCHE_MAX);
        if (null === $accroche || $accroche === (string) $profil->getResume()) {
            return null;
        }

        return new ElementProposition(Action::PROFIL_ACCROCHE, 'Modifier l\'accroche du profil', ['accroche' => $accroche], [['champ' => 'Accroche', 'avant' => $profil->getResume(), 'apres' => $accroche]]);
    }

    /** @param array<string, mixed> $demande */
    private function competences(Profil $profil, array $demande): ?ElementProposition
    {
        $ajouter = ChampsValides::liste(self::liste($demande['competences_a_ajouter'] ?? null), 'competences_a_ajouter', self::MAX_COMPETENCES, self::MAX_LONGUEUR_COMPETENCE) ?? [];
        $retirer = ChampsValides::liste(self::liste($demande['competences_a_retirer'] ?? null), 'competences_a_retirer', self::MAX_COMPETENCES, self::MAX_LONGUEUR_COMPETENCE) ?? [];
        $actuelles = $profil->getCompetences();
        $apres = ChampsProfil::competences($actuelles, $ajouter, $retirer);
        if ([] === $ajouter && [] === $retirer || $apres === $actuelles) {
            return null;
        }

        return new ElementProposition(
            Action::PROFIL_COMPETENCES,
            'Modifier les compétences du profil',
            ['ajouter' => $ajouter, 'retirer' => $retirer],
            [['champ' => 'Compétences', 'avant' => implode(', ', $actuelles), 'apres' => implode(', ', $apres)]],
        );
    }

    /**
     * Langues ou formations : la liste reçue remplace la liste actuelle.
     *
     * @param list<array<string, string>> $actuelles
     * @param array{0: list<string>, 1: string} $forme [clés de chaque ligne, clé obligatoire]
     */
    private function enregistrements(array $actuelles, mixed $valeur, array $forme, string $action, string $libelle, string $champ): ?ElementProposition
    {
        if (!is_array($valeur)) {
            return null;
        }
        [$cles, $obligatoire] = $forme;
        if (count($valeur) > self::MAX_LIGNES) {
            throw new ErreurMcp(sprintf('« %s » a trop de lignes : %d au plus.', $champ, self::MAX_LIGNES));
        }
        $lignes = Normalisation::enregistrements($valeur, $cles);
        foreach ($lignes as $ligne) {
            $this->verifierLigne($ligne, $obligatoire, $champ);
        }
        if ($lignes === $actuelles) {
            return null;
        }

        return new ElementProposition(
            $action,
            sprintf('Remplacer la liste « %s » du profil', mb_strtolower($libelle)),
            ['lignes' => $lignes],
            [['champ' => $libelle, 'avant' => ChampsProfil::afficherEnregistrements($actuelles, $cles), 'apres' => ChampsProfil::afficherEnregistrements($lignes, $cles)]],
        );
    }

    /** @param array<string, string> $ligne */
    private function verifierLigne(array $ligne, string $obligatoire, string $champ): void
    {
        if ('' === ($ligne[$obligatoire] ?? '')) {
            throw new ErreurMcp(sprintf('« %s » : chaque ligne doit avoir « %s ».', $champ, $obligatoire));
        }
        foreach ($ligne as $cle => $texte) {
            ChampsValides::texte($texte, $champ.'.'.$cle, self::MAX_LONGUEUR_CHAMP);
        }
    }

    private function experience(Profil $profil, mixed $brut): ?ElementProposition
    {
        if (null === $brut) {
            return null;
        }
        if (!is_array($brut)) {
            throw new ErreurMcp('« experience » doit être un objet (poste, entreprise, debut, fin, perimetre, resultats, technologies, et id pour modifier une expérience existante).');
        }
        $champs = ChampsExperience::normaliser($brut);
        $id = isset($brut['id']) && is_numeric($brut['id']) ? (int) $brut['id'] : null;

        return null === $id ? $this->ajoutExperience($champs) : $this->modificationExperience($profil, $id, $champs);
    }

    /** @param array<string, string|list<string>> $champs */
    private function ajoutExperience(array $champs): ElementProposition
    {
        if ('' === ($champs['poste'] ?? '') && '' === ($champs['entreprise'] ?? '')) {
            throw new ErreurMcp('Pour ajouter une expérience, indiquez au moins « poste » ou « entreprise » (ou « id » pour en modifier une).');
        }
        $titre = trim(sprintf('%s — %s', $champs['poste'] ?? 'Poste', $champs['entreprise'] ?? ''), ' —');

        return new ElementProposition(Action::PROFIL_EXPERIENCE_AJOUTER, 'Ajouter l\'expérience : '.$titre, ['champs' => $champs], ChampsExperience::changements($champs, []));
    }

    /** @param array<string, string|list<string>> $champs */
    private function modificationExperience(Profil $profil, int $id, array $champs): ?ElementProposition
    {
        $experience = $this->trouver($profil, $id);
        $champs = ChampsExperience::differences($experience, $champs);
        if ([] === $champs) {
            return null;
        }

        return new ElementProposition(
            Action::PROFIL_EXPERIENCE_MODIFIER,
            'Modifier l\'expérience : '.$experience->libelle(),
            ['id' => $id, 'champs' => $champs],
            ChampsExperience::changements($champs, ChampsExperience::valeurs($experience)),
        );
    }

    /** @throws ErreurMcp */
    private function trouver(Profil $profil, int $id): Experience
    {
        foreach ($profil->getExperiences() as $experience) {
            if ($experience->getId() === $id) {
                return $experience;
            }
        }

        throw new ErreurMcp(sprintf('Expérience n°%d introuvable dans le profil. Utilisez lire_profil pour voir les numéros.', $id));
    }

    /** @return array<mixed>|null */
    private static function liste(mixed $valeur): ?array
    {
        return is_array($valeur) ? $valeur : null;
    }
}
