<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/** Une génération tourne déjà pour cette offre (double envoi, second onglet). */
final class GenerationEnCours extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Une génération est déjà en cours pour cette offre.');
    }
}
