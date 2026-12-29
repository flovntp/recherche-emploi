<?php

declare(strict_types=1);

namespace App\Candidature;

/** L'annonce collée est celle d'une offre déjà liée à une autre candidature. Le message est affichable tel quel. */
final class OffreDejaSuivie extends \RuntimeException
{
    public static function par(Candidature $autre): self
    {
        return new self(sprintf('Cette offre est déjà dans votre suivi : %s — %s.', $autre->getEntreprise(), $autre->getIntitule()));
    }
}
