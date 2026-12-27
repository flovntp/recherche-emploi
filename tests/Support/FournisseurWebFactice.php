<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurAvecWeb;
use App\Ia\ResultatTest;

/** Faux fournisseur avec recherche web : renvoie une réponse préparée (ou une erreur) et compte les appels. */
final class FournisseurWebFactice implements FournisseurAvecWeb
{
    public int $appels = 0;

    /** @param array<mixed>|ErreurFournisseur $reponse */
    public function __construct(private readonly array|ErreurFournisseur $reponse, private readonly string $identifiant = 'claude')
    {
    }

    public function identifiant(): string
    {
        return $this->identifiant;
    }

    public function nom(): string
    {
        return 'Fournisseur web factice';
    }

    public function disponible(): bool
    {
        return true;
    }

    public function testerConnexion(): ResultatTest
    {
        return new ResultatTest(true, 'ok');
    }

    public function demander(string $prompt, array $schema): array
    {
        throw new \LogicException('Seule la recherche web est attendue.');
    }

    public function rechercherSurLeWeb(string $prompt, array $schema): array
    {
        ++$this->appels;
        if ($this->reponse instanceof ErreurFournisseur) {
            throw $this->reponse;
        }

        return $this->reponse;
    }
}
