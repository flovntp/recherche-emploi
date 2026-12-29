<?php

declare(strict_types=1);

namespace App\Ia;

use Symfony\Component\Filesystem\Filesystem;

/** Dossiers de travail vides des CLI d'IA : elles n'y trouvent aucun fichier de l'appli. */
final class DossierVide
{
    private const PREFIXE = 'vntp-ia-vide-';

    private const DROITS = 0o700;

    /**
     * Appelle $action(string $dossier) avec un dossier vide. C'est le même d'un appel à l'autre (Claude garde un historique
     * par dossier de travail) ; s'il n'est pas sûr, un dossier neuf est créé, puis supprimé après l'appel.
     */
    public static function pendant(callable $action): mixed
    {
        $stable = self::stable();
        if (null !== $stable) {
            return $action($stable);
        }
        $neuf = self::neuf(self::PREFIXE);
        try {
            return $action($neuf);
        } finally {
            (new Filesystem())->remove($neuf);
        }
    }

    /**
     * Dossier neuf au nom aléatoire, à supprimer par l'appelant : mkdir() échoue s'il existe déjà.
     *
     * @throws ErreurFournisseur
     */
    public static function neuf(string $prefixe): string
    {
        $dossier = sys_get_temp_dir().'/'.$prefixe.bin2hex(random_bytes(8));
        if (!@mkdir($dossier, self::DROITS)) {
            throw ErreurFournisseur::reponseInvalide('dossier temporaire impossible à créer');
        }

        return $dossier;
    }

    /** Le dossier stable de l'utilisateur ; null s'il n'est pas un vrai dossier (pas un lien), à lui et vide. */
    private static function stable(): ?string
    {
        $utilisateur = self::utilisateur();
        $dossier = sys_get_temp_dir().'/'.self::PREFIXE.$utilisateur;
        if (!is_dir($dossier)) {
            @mkdir($dossier, self::DROITS);
        }
        clearstatcache(true, $dossier);
        if (is_link($dossier) || !is_dir($dossier) || fileowner($dossier) !== $utilisateur) {
            return null;
        }
        @chmod($dossier, self::DROITS);

        return ['.', '..'] === @scandir($dossier) ? $dossier : null;
    }

    /** Numéro de l'utilisateur courant ; sans l'extension posix, le propriétaire d'un fichier qu'il vient de créer. */
    private static function utilisateur(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }
        $temoin = tempnam(sys_get_temp_dir(), self::PREFIXE);
        if (false === $temoin) {
            return -1;
        }
        $proprietaire = fileowner($temoin);
        @unlink($temoin);

        return false === $proprietaire ? -1 : $proprietaire;
    }
}
