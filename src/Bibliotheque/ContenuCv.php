<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Profil\Normalisation;

/** Contenu structuré d'un CV (base ou variante) : ce que l'IA produit, ce que le formulaire édite, ce que le PDF affiche. */
final class ContenuCv
{
    public const CLES_EXPERIENCE = ['poste', 'entreprise', 'periode'];
    public const CLES_FORMATION = ['intitule', 'etablissement', 'annee'];
    public const CLES_LANGUE = ['langue', 'niveau'];

    /**
     * @param list<string>                                                                          $competences
     * @param list<array{poste: string, entreprise: string, periode: string, points: list<string>}> $experiences
     * @param list<array{intitule: string, etablissement: string, annee: string}>                   $formations
     * @param list<array{langue: string, niveau: string}>                                           $langues
     */
    public function __construct(
        public readonly string $titre,
        public readonly string $accroche,
        public readonly array $competences,
        public readonly array $experiences,
        public readonly array $formations,
        public readonly array $langues,
    ) {
    }

    /**
     * Nettoie une saisie (réponse de l'IA, formulaire ou JSON stocké) : clés inconnues ignorées, lignes vides écartées.
     *
     * @param array<mixed> $donnees
     */
    public static function depuisTableau(array $donnees): self
    {
        return new self(
            Normalisation::chaine($donnees['titre'] ?? null) ?? '',
            Normalisation::chaine($donnees['accroche'] ?? null) ?? '',
            Normalisation::liste($donnees['competences'] ?? []),
            self::experiences($donnees['experiences'] ?? []),
            Normalisation::enregistrements($donnees['formations'] ?? [], self::CLES_FORMATION),
            Normalisation::enregistrements($donnees['langues'] ?? [], self::CLES_LANGUE),
        );
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'titre' => $this->titre,
            'accroche' => $this->accroche,
            'competences' => $this->competences,
            'experiences' => $this->experiences,
            'formations' => $this->formations,
            'langues' => $this->langues,
        ];
    }

    /** @return list<array{poste: string, entreprise: string, periode: string, points: list<string>}> */
    private static function experiences(mixed $valeur): array
    {
        $resultat = [];
        foreach (is_array($valeur) ? $valeur : [] as $ligne) {
            $ligne = is_array($ligne) ? $ligne : [];
            $experience = Normalisation::enregistrements([$ligne], self::CLES_EXPERIENCE)[0] ?? array_fill_keys(self::CLES_EXPERIENCE, '');
            $points = Normalisation::liste($ligne['points'] ?? []);
            if ('' !== implode('', $experience) || [] !== $points) {
                $resultat[] = $experience + ['points' => $points];
            }
        }

        return $resultat;
    }
}
