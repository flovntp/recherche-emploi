<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\EtapeAssistant;
use App\Mcp\Branchement\JetonAMontrer;
use App\Mcp\Serveur\JetonMcp;
use App\Mcp\Serveur\TransportHttp;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Étape 6 (facultative) : brancher Claude sur /mcp. L'adresse proposée est celle par laquelle l'utilisateur
 * consulte l'appli ; le jeton n'est rendu que juste après sa création.
 */
class EtapeMcp implements EtapeConfiguration
{
    /** Écrit à la place du jeton dans tout ce qui est visible. */
    private const JETON_MASQUE = '<jeton>';

    public function __construct(
        private readonly RequestStack $requetes,
        private readonly JetonMcp $jetons,
        private readonly JetonAMontrer $aMontrer,
        private readonly TransportHttp $transport,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function etape(): EtapeAssistant
    {
        return EtapeAssistant::Mcp;
    }

    public function donnees(): array
    {
        $requete = $this->requetes->getCurrentRequest() ?? throw new \LogicException('L\'étape 6 s\'affiche dans une requête.');
        $jeton = $this->aMontrer->prendre($requete);

        return ['mcp' => [
            'configure' => null !== $this->jetons->actif(),
            'impose' => $this->jetons->impose(),
            'jeton' => $jeton,
            'hote' => $requete->getHost(),
            'hoteAccepte' => $this->transport->accepte($requete->getHost()),
            'reglages' => null === $jeton ? [] : $this->reglages($requete, $jeton),
        ]];
    }

    /**
     * Ce qui se copie dans un client : le texte montré porte un jeton factice, le texte copié le vrai.
     *
     * @return list<array{libelle: string, visible: string, copie: string}>
     */
    private function reglages(Request $requete, #[\SensitiveParameter] string $jeton): array
    {
        $adresse = $requete->getSchemeAndHttpHost().$this->urls->generate('mcp');

        return [
            [
                'libelle' => 'Claude Code : commande à coller dans un terminal',
                'visible' => JetonMcp::commandeClaude($adresse, self::JETON_MASQUE),
                'copie' => JetonMcp::commandeClaude($adresse, $jeton),
            ],
            [
                'libelle' => 'Claude Desktop : contenu de claude_desktop_config.json',
                'visible' => JetonMcp::configurationDesktop($adresse, self::JETON_MASQUE),
                'copie' => JetonMcp::configurationDesktop($adresse, $jeton),
            ],
        ];
    }
}
