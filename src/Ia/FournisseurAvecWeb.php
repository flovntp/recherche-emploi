<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Fournisseur dont l'agent sait chercher sur le web (aujourd'hui : Claude Code). Un appel dure plusieurs minutes :
 * il ne se fait jamais dans une requête web.
 */
interface FournisseurAvecWeb extends FournisseurIa
{
    /**
     * Comme demander(), mais l'agent peut chercher et lire des pages web (aucun autre outil).
     *
     * @param array<string, mixed> $schema
     *
     * @return array<mixed>
     *
     * @throws ErreurFournisseur
     */
    public function rechercherSurLeWeb(string $prompt, array $schema): array;
}
