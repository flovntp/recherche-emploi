<?php

declare(strict_types=1);

namespace App\Profil\Form;

use App\Profil\Normalisation;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * Liste d'enregistrements (formations, langues, liens) <-> texte, une ligne par enregistrement,
 * champs séparés par « | » (ex. « Master | Université | 2015 »).
 *
 * @implements DataTransformerInterface<list<array<string, string>>, string>
 */
final class EnregistrementsTransformer implements DataTransformerInterface
{
    private const SEPARATEUR = ' | ';

    /** @param list<string> $cles */
    public function __construct(private readonly array $cles)
    {
    }

    public function transform(mixed $value): string
    {
        $lignes = [];
        foreach (is_array($value) ? $value : [] as $enregistrement) {
            $lignes[] = rtrim(implode(self::SEPARATEUR, array_map(static fn (string $cle): string => (string) ($enregistrement[$cle] ?? ''), $this->cles)), ' |');
        }

        return implode("\n", $lignes);
    }

    /** @return list<array<string, string>> */
    public function reverseTransform(mixed $value): array
    {
        $enregistrements = [];
        foreach (Normalisation::liste((string) $value) as $ligne) {
            $morceaux = array_map('trim', explode('|', $ligne, count($this->cles)));
            $enregistrements[] = array_combine($this->cles, array_pad($morceaux, count($this->cles), ''));
        }

        return $enregistrements;
    }
}
