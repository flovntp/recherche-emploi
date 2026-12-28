<?php

declare(strict_types=1);

namespace App\Reglages;

use Symfony\Component\HttpFoundation\Request;

/**
 * Message d'une action de Réglages, affiché dans le bloc concerné et non en haut de page : gardé en session
 * le temps de la redirection, hors des messages flash (qui s'afficheraient aussi en haut), et montré une seule fois.
 */
final class MessageBloc
{
    public const RELANCE = 'relance';
    private const PREFIXE = 'reglages_message_';

    public function annoncer(Request $requete, string $bloc, string $type, string $message): void
    {
        $requete->getSession()->set(self::PREFIXE.$bloc, ['type' => $type, 'message' => $message]);
    }

    /** @return array{type: string, message: string}|null */
    public function prendre(Request $requete, string $bloc): ?array
    {
        return $requete->getSession()->remove(self::PREFIXE.$bloc);
    }
}
