<?php

declare(strict_types=1);

namespace App\Mcp\Branchement;

use App\Mcp\Serveur\JetonMcp;
use Symfony\Component\HttpFoundation\Request;

/**
 * « Le jeton vient d'être créé, montre-le une fois » : la session ne garde que ce drapeau, jamais le jeton
 * (il est relu du coffre au moment de l'affichage). Le drapeau tombe au premier affichage.
 */
class JetonAMontrer
{
    private const CLE_SESSION = 'mcp_jeton_a_montrer';

    public function __construct(private readonly JetonMcp $jetons)
    {
    }

    public function annoncer(Request $requete): void
    {
        $requete->getSession()->set(self::CLE_SESSION, true);
    }

    /** Le jeton à afficher sur cette page, ou null. La réponse qui le porte est alors exclue de tout cache. */
    public function prendre(Request $requete): ?string
    {
        if (true !== $requete->getSession()->remove(self::CLE_SESSION)) {
            return null;
        }
        SansCache::exiger($requete);

        return $this->jetons->actif();
    }
}
