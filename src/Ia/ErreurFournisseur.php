<?php

declare(strict_types=1);

namespace App\Ia;

/** Erreur d'un fournisseur d'IA ; le message est destiné à l'utilisateur (en français, sans secret). */
final class ErreurFournisseur extends \RuntimeException
{
    private const EXTRAIT_MAX = 300;

    public static function binaireIntrouvable(string $binaire): self
    {
        return new self(sprintf('Programme « %s » introuvable : installez-le sur la machine qui fait tourner l\'appli (voir les étapes de connexion dans Réglages).', $binaire));
    }

    private bool $delai = false;

    public static function delaiDepasse(string $nom, int $delai): self
    {
        $erreur = new self(sprintf('%s n\'a pas répondu en %d secondes.', $nom, $delai));
        $erreur->delai = true;

        return $erreur;
    }

    /** Le programme n'a pas répondu à temps (et non : il a répondu par une erreur). */
    public function estDelai(): bool
    {
        return $this->delai;
    }

    private bool $sessionPerdue = false;

    public static function sessionPerdue(string $nom): self
    {
        $erreur = new self(sprintf('%s ne retrouve plus la session de cette discussion.', $nom));
        $erreur->sessionPerdue = true;

        return $erreur;
    }

    /** La session à reprendre n'existe plus : le tour peut être rejoué sans elle. */
    public function estSessionPerdue(): bool
    {
        return $this->sessionPerdue;
    }

    public static function nonConnecte(string $nom, string $detail): self
    {
        return new self(sprintf('%s a échoué (connexion ou jeton à vérifier) : %s', $nom, self::extrait($detail)));
    }

    public static function reponseInvalide(string $detail, string $reponse = ''): self
    {
        $suite = '' === trim($reponse) ? '' : ' Réponse reçue : '.self::extrait($reponse);

        return new self('Réponse de l\'IA inutilisable : '.$detail.'.'.$suite);
    }

    private static function extrait(string $texte): string
    {
        $texte = trim((string) preg_replace('/\s+/u', ' ', $texte));

        return mb_strlen($texte) > self::EXTRAIT_MAX ? mb_substr($texte, 0, self::EXTRAIT_MAX).'…' : $texte;
    }
}
