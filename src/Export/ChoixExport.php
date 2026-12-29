<?php

declare(strict_types=1);

namespace App\Export;

use Symfony\Component\HttpFoundation\Request;

/** Ce que la personne a choisi sur la page Exports, lu dans l'adresse. */
final readonly class ChoixExport
{
    /** @param list<RubriqueExport> $rubriques */
    private function __construct(
        public string $periode,
        public ?string $du,
        public ?string $au,
        public array $rubriques,
    ) {
    }

    /** Toute valeur inconnue ou du mauvais type est ignorée. */
    public static function depuisRequete(Request $request): self
    {
        $saisie = $request->query->all();
        $texte = static fn (string $cle): ?string => is_string($saisie[$cle] ?? null) ? $saisie[$cle] : null;

        $rubriques = RubriqueExport::cases();
        if ('1' === $texte('choisi')) {
            $cochees = is_array($saisie['rubriques'] ?? null) ? $saisie['rubriques'] : [];
            $rubriques = array_values(array_filter($rubriques, static fn (RubriqueExport $r): bool => in_array($r->value, $cochees, true)));
        }

        return new self(Periode::code($texte('periode') ?? ''), $texte('du'), $texte('au'), $rubriques);
    }

    public function contient(RubriqueExport $rubrique): bool
    {
        return in_array($rubrique, $this->rubriques, true);
    }

    /** @return array<string, string|list<string>> à remettre dans une adresse */
    public function parametres(): array
    {
        return array_filter([
            'periode' => $this->periode,
            'du' => $this->du,
            'au' => $this->au,
            'rubriques' => array_column($this->rubriques, 'value'),
            'choisi' => '1',
        ], static fn (mixed $valeur): bool => null !== $valeur);
    }
}
