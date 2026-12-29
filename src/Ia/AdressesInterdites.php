<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Adresses que WebFetch ne doit jamais ouvrir : la machine, le réseau local, Tailscale et l'appli elle-même, qui n'a pas
 * de connexion. Une page piégée pourrait sinon demander à l'IA d'y agir.
 */
final class AdressesInterdites
{
    /**
     * Un astérisque ne vaut que pour un morceau entre deux points, sauf « *. » en tête. 100.* et 172.* sont plus larges
     * que les plages privées, choix assumé (aucun site d'emploi n'a une adresse IP nue). Les adresses IPv6 et les noms
     * sans point sont refusés par WebFetch lui-même.
     */
    public const DOMAINES = [
        'localhost', '*.localhost', 'ts.net', '*.ts.net', '*.internal', '*.local', '*.lan', '*.home.arpa',
        '0.*.*.*', '10.*.*.*', '100.*.*.*', '127.*.*.*', '169.254.*.*', '172.*.*.*', '192.168.*.*',
    ];

    /** Règles de --disallowedTools, en un seul argument : les domaines ci-dessus, puis l'hôte de l'appli. */
    public static function regles(string $adresseAppli): string
    {
        $domaines = self::DOMAINES;
        $hote = strtolower((string) parse_url($adresseAppli, PHP_URL_HOST));
        // Un autre caractère (virgule, parenthèse, astérisque) fausserait la liste des règles.
        if (1 === preg_match('/^[a-z0-9.-]+$/D', $hote) && !in_array($hote, $domaines, true)) {
            $domaines[] = $hote;
        }

        return implode(',', array_map(static fn (string $domaine): string => 'WebFetch(domain:'.$domaine.')', $domaines));
    }
}
