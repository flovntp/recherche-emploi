<?php

declare(strict_types=1);

namespace App\Profil\Form;

use App\Profil\Normalisation;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * Liste de textes <-> zone de texte (une entrée par ligne, ou séparées par des virgules).
 *
 * @implements DataTransformerInterface<list<string>, string>
 */
final class ListeTransformer implements DataTransformerInterface
{
    public function __construct(private readonly string $separateur = Normalisation::PAR_LIGNE)
    {
    }

    public function transform(mixed $value): string
    {
        return implode(Normalisation::PAR_LIGNE === $this->separateur ? "\n" : ', ', is_array($value) ? $value : []);
    }

    /** @return list<string> */
    public function reverseTransform(mixed $value): array
    {
        return Normalisation::liste((string) $value, $this->separateur);
    }
}
