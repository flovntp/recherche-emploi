<?php

declare(strict_types=1);

namespace App\Export;

/** Les démarches d'une période, rangées par rubrique puis par date croissante. */
final readonly class Recapitulatif
{
    /** @var list<LigneDemarche> */
    private array $lignes;

    /** @param list<LigneDemarche> $lignes */
    public function __construct(
        public Periode $periode,
        array $lignes,
    ) {
        $ordre = array_flip(array_column(RubriqueExport::cases(), 'value'));
        usort($lignes, static fn (LigneDemarche $a, LigneDemarche $b): int => [$ordre[$a->rubrique->value], $a->date] <=> [$ordre[$b->rubrique->value], $b->date]);
        $this->lignes = $lignes;
    }

    /** @return list<array{rubrique: RubriqueExport, lignes: list<LigneDemarche>}> les rubriques non vides */
    public function groupes(): array
    {
        $groupes = [];
        foreach (RubriqueExport::cases() as $rubrique) {
            $lignes = $this->lignesDe($rubrique);
            if ([] !== $lignes) {
                $groupes[] = ['rubrique' => $rubrique, 'lignes' => $lignes];
            }
        }

        return $groupes;
    }

    /** @return list<LigneDemarche> */
    public function lignes(): array
    {
        return $this->lignes;
    }

    public function nombre(RubriqueExport $rubrique): int
    {
        return count($this->lignesDe($rubrique));
    }

    public function total(): int
    {
        return count($this->lignes);
    }

    /** @return list<LigneDemarche> */
    private function lignesDe(RubriqueExport $rubrique): array
    {
        return array_values(array_filter($this->lignes, static fn (LigneDemarche $l): bool => $l->rubrique === $rubrique));
    }
}
