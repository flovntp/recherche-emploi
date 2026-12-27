<?php

declare(strict_types=1);

namespace App\Donnees;

/**
 * Secrets propres à l'instance, générés au premier démarrage du conteneur (docker/entrypoint.sh) dans
 * DATA_DIR/instance.conf, au format « NOM=valeur » par ligne. Ils ne comblent que les variables absentes
 * ou vides de l'environnement : ce qui est fourni par l'environnement (VPS) prime toujours.
 * Lu à chaque démarrage du noyau, donc aussi par `docker compose exec … php bin/console`.
 */
final class ConfigurationInstance
{
    public const FICHIER = 'instance.conf';

    /** Les seules variables que ce fichier peut fournir. */
    private const NOMS = ['APP_SECRET', 'APP_CLE_SECRETS'];

    /** Charge le fichier du dossier de données de l'environnement, s'il existe. */
    public static function chargerDepuisEnvironnement(): void
    {
        $dossier = $_SERVER['DATA_DIR'] ?? $_ENV['DATA_DIR'] ?? '';
        if (!\is_string($dossier) || !str_starts_with($dossier, '/')) {
            return;
        }
        $contenu = @file_get_contents(rtrim($dossier, '/').'/'.self::FICHIER);
        if (false === $contenu) {
            return;
        }
        foreach (self::lire($contenu) as $nom => $valeur) {
            if ('' === (string) ($_SERVER[$nom] ?? $_ENV[$nom] ?? '')) {
                $_SERVER[$nom] = $_ENV[$nom] = $valeur;
                putenv($nom.'='.$valeur);
            }
        }
    }

    /** @return array<string, string> les variables connues du contenu, sans valeur vide */
    public static function lire(string $contenu): array
    {
        $variables = [];
        foreach (preg_split('/\R/', $contenu) ?: [] as $ligne) {
            [$nom, $valeur] = array_pad(explode('=', trim($ligne), 2), 2, '');
            if (\in_array($nom, self::NOMS, true) && '' !== $valeur) {
                $variables[$nom] = $valeur;
            }
        }

        return $variables;
    }
}
