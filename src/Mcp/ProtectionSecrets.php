<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Configuration\CoffreSecrets;

/** Aucun secret ne sort par un outil, et aucune proposition ne peut en contenir : tout passe par le coffre. */
class ProtectionSecrets
{
    public function __construct(private readonly CoffreSecrets $coffre)
    {
    }

    /** Remplace toute valeur de secret connue par « ••• » (réponses et messages d'erreur des outils). */
    public function masquer(string $texte): string
    {
        return $this->coffre->masquer($texte);
    }

    /**
     * @param array<mixed> $donnees
     *
     * @throws ErreurMcp une valeur ressemble à une clé ou un jeton connu
     */
    public function verifier(array $donnees): void
    {
        $suspect = false;
        array_walk_recursive($donnees, function (mixed $valeur) use (&$suspect): void {
            if (is_string($valeur) && $this->coffre->masquer($valeur) !== $valeur) {
                $suspect = true;
            }
        });
        if ($suspect) {
            throw new ErreurMcp('Cette proposition contient une valeur qui ressemble à une clé ou à un jeton enregistré. Les clés et jetons se saisissent dans Réglages, jamais dans une proposition : retirez-la et recommencez.');
        }
    }
}
