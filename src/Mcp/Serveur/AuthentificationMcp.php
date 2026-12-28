<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use App\Configuration\CoffreSecrets;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Garde de /mcp : jeton Bearer comparé en temps constant. Un jeton absent ou faux donne 401 sans détail ; aucun jeton configuré, 503. */
class AuthentificationMcp
{
    public function __construct(private readonly CoffreSecrets $coffre)
    {
    }

    /** @return Response|null la réponse de refus, ou null si la requête est autorisée */
    public function refus(Request $requete): ?Response
    {
        $attendu = $this->coffre->lire(CoffreSecrets::MCP_TOKEN);
        if (null === $attendu) {
            return new JsonResponse(['erreur' => 'Le serveur MCP est désactivé : aucun jeton n\'est configuré. Dans l\'appli, ouvrez la configuration à l\'étape 6 « Branchement dans Claude », puis « Créer le jeton » (en secours : « php bin/console app:mcp:generer-jeton »).'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $fourni = self::jetonFourni($requete);
        if (null === $fourni || !hash_equals($attendu, $fourni)) {
            return new Response('', Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }

        return null;
    }

    private static function jetonFourni(Request $requete): ?string
    {
        $entete = (string) $requete->headers->get('Authorization', '');

        return 1 === preg_match('/^Bearer\s+(\S+)$/i', trim($entete), $trouve) ? $trouve[1] : null;
    }
}
