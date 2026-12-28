<?php

declare(strict_types=1);

namespace App\Configuration;

use Symfony\Component\Clock\ClockInterface;

/**
 * Point unique de lecture et d'écriture des secrets de l'application (clés d'API, jetons des CLI d'IA).
 * Priorité : la variable d'environnement, si elle est remplie, puis la valeur saisie dans l'interface (en base).
 * Une valeur ne sort jamais de cette classe vers l'interface : seul l'état (configurée / absente) s'affiche.
 */
class CoffreSecrets
{
    public const ADZUNA_APP_ID = 'ADZUNA_APP_ID';
    public const ADZUNA_APP_KEY = 'ADZUNA_APP_KEY';
    public const FRANCE_TRAVAIL_CLIENT_ID = 'FRANCE_TRAVAIL_CLIENT_ID';
    public const FRANCE_TRAVAIL_CLIENT_SECRET = 'FRANCE_TRAVAIL_CLIENT_SECRET';
    public const CLAUDE_CODE_OAUTH_TOKEN = 'CLAUDE_CODE_OAUTH_TOKEN';
    public const MISTRAL_API_KEY = 'MISTRAL_API_KEY';
    /** Jeton exigé par le point /mcp du serveur MCP. */
    public const MCP_TOKEN = 'MCP_TOKEN';
    /** Clés VAPID des notifications push (app:notifications:generer-cles) : la privée est un secret, la publique est lue par le navigateur. */
    public const VAPID_PRIVATE_KEY = 'VAPID_PRIVATE_KEY';
    public const VAPID_PUBLIC_KEY = 'VAPID_PUBLIC_KEY';

    public const NOMS = [
        self::ADZUNA_APP_ID,
        self::ADZUNA_APP_KEY,
        self::FRANCE_TRAVAIL_CLIENT_ID,
        self::FRANCE_TRAVAIL_CLIENT_SECRET,
        self::CLAUDE_CODE_OAUTH_TOKEN,
        self::MISTRAL_API_KEY,
        self::MCP_TOKEN,
        self::VAPID_PRIVATE_KEY,
        self::VAPID_PUBLIC_KEY,
    ];

    private const LONGUEUR_MIN_MASQUEE = 4;
    private const MASQUE = '•••';

    /** @param array<string, ?string> $env valeurs des variables d'environnement, par nom */
    public function __construct(
        private readonly array $env,
        private readonly TableSecrets $table,
        private readonly ClockInterface $horloge,
        private readonly ChiffreurSecrets $chiffreur,
    ) {
    }

    /** Valeur effective (environnement d'abord, base ensuite), ou null. À ne passer qu'à un client HTTP ou à un processus. */
    public function lire(string $nom): ?string
    {
        $this->verifierNom($nom);
        $env = trim((string) ($this->env[$nom] ?? ''));

        return '' !== $env ? $env : $this->valeurEnBase($nom);
    }

    public function etat(string $nom): EtatSecret
    {
        return null === $this->lire($nom) ? EtatSecret::Absente : EtatSecret::Configuree;
    }

    /**
     * La valeur saisie est gardée en base, chiffrée ; une variable d'environnement remplie reste prioritaire.
     *
     * @throws ErreurSecret clé maîtresse absente ou invalide
     */
    public function enregistrer(string $nom, #[\SensitiveParameter] string $valeur): void
    {
        $this->verifierNom($nom);
        $valeur = trim($valeur);
        if ('' === $valeur) {
            throw new \InvalidArgumentException('Une valeur vide n\'est pas enregistrée.');
        }
        $this->table->ecrire($nom, $this->chiffreur->chiffrer($nom, $valeur), $this->horloge->now());
    }

    /** Retire la valeur saisie dans l'interface (la variable d'environnement n'est pas touchée). */
    public function effacer(string $nom): void
    {
        $this->verifierNom($nom);
        $this->table->supprimer($nom);
    }

    /** Remplace toute valeur de secret connue par « ••• » : à appliquer avant d'afficher ou de garder un message d'erreur externe. */
    public function masquer(string $texte): string
    {
        foreach (self::NOMS as $nom) {
            $valeur = $this->lire($nom);
            if (null !== $valeur && mb_strlen($valeur) >= self::LONGUEUR_MIN_MASQUEE) {
                $texte = str_replace(self::formesConnues($valeur), self::MASQUE, $texte);
            }
        }

        return $texte;
    }

    /**
     * La valeur telle quelle et ses formes encodées dans une adresse (une erreur HTTP recopie souvent l'URL appelée).
     *
     * @return list<string>
     */
    private static function formesConnues(#[\SensitiveParameter] string $valeur): array
    {
        return array_values(array_unique([$valeur, rawurlencode($valeur), urlencode($valeur)]));
    }

    /** Lecture en base, déchiffrée. Une valeur illisible (clé absente, fausse, valeur altérée) compte comme absente : aucune page ne plante. */
    protected function valeurEnBase(string $nom): ?string
    {
        $stocke = $this->table->lire($nom);
        if (null === $stocke) {
            return null;
        }
        try {
            return $this->chiffreur->dechiffrer($nom, $stocke);
        } catch (ErreurSecret) {
            return null;
        }
    }

    private function verifierNom(string $nom): void
    {
        if (!in_array($nom, self::NOMS, true)) {
            throw new \InvalidArgumentException(sprintf('Secret inconnu : %s.', $nom));
        }
    }
}
