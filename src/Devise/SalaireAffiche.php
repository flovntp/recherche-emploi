<?php

declare(strict_types=1);

namespace App\Devise;

use App\Offre\Offre;
use App\Offre\SalaireAnnuel;
use App\Offre\Source\TexteSalaire;

/**
 * Le salaire à écrire sur une offre, toujours en euros : « 50 – 60 k€/an », « ≈ 49 – 62 k€/an » s'il est converti, et
 * « ≈ 33 – 47 €/h (≈ 60 – 85 k€/an) » s'il est donné à l'heure (de même au jour, à la semaine ou au mois).
 */
final class SalaireAffiche
{
    /** Espace insécable : l'unité ne passe pas seule à la ligne. */
    private const K_EUROS_PAR_AN = "\u{A0}k€/an";
    private const UNITES = ['hourly' => 'h', 'daily' => 'jour', 'weekly' => 'semaine', 'monthly' => 'mois'];

    public function __construct(private readonly ConvertisseurEuros $convertisseur)
    {
    }

    /** Le texte d'origine ne reste que s'il est impossible à convertir (montant ou devise illisible, aucun taux disponible). */
    public function texte(Offre $offre): ?string
    {
        $texte = $offre->getSalaireTexte();
        $salaire = SalaireAnnuel::de($offre);
        $devise = $salaire->devise ?? (null === $texte ? ConvertisseurEuros::EURO : null);
        if (null === $devise) {
            return $texte;
        }
        $min = null === $salaire->min ? null : $this->convertisseur->enEuros($salaire->min, $devise);
        $max = null === $salaire->max ? null : $this->convertisseur->enEuros($salaire->max, $devise);

        return $this->ecrire($min, $max, $salaire->periode, ConvertisseurEuros::EURO === $devise) ?? $texte;
    }

    /**
     * @param list<Offre> $offres
     *
     * @return array<int, string> le salaire des offres qui en ont un, par identifiant d'offre
     */
    public function textes(array $offres): array
    {
        $textes = [];
        foreach ($offres as $offre) {
            $texte = $this->texte($offre);
            if (null !== $texte) {
                $textes[(int) $offre->getId()] = $texte;
            }
        }

        return $textes;
    }

    /** Les montants reçus sont annuels ; ceux de la période s'en déduisent. Un montant converti est arrondi à l'unité. */
    private function ecrire(?int $min, ?int $max, ?string $periode, bool $exact): ?string
    {
        $prefixe = $exact ? '' : '≈ ';
        $unite = self::UNITES[$periode ?? ''] ?? null;
        $annuel = $this->fourchette($min, $max, 1000, $exact && null === $unite ? 1 : 0);
        if (null === $annuel || null === $unite) {
            return null === $annuel ? null : $prefixe.$annuel.self::K_EUROS_PAR_AN;
        }
        $montants = $this->fourchette($min, $max, (int) TexteSalaire::versAnnuel(1, $periode), $exact ? 2 : 0);

        return $prefixe.$montants."\u{A0}€/".$unite.' (≈ '.$annuel.self::K_EUROS_PAR_AN.')';
    }

    /** « 33 – 47 », ou « 33 » si les bornes se confondent ; null si aucun montant ne reste après l'arrondi. */
    private function fourchette(?int $min, ?int $max, int $diviseur, int $decimales): ?string
    {
        $bornes = [];
        foreach ([$min, $max] as $montant) {
            $valeur = round(($montant ?? 0) / $diviseur, $decimales);
            if ($valeur > 0) {
                $nombre = number_format($valeur, $decimales, ',', "\u{202F}");
                $bornes[] = $decimales > 0 ? rtrim(rtrim($nombre, '0'), ',') : $nombre;
            }
        }

        return [] === $bornes ? null : implode(' – ', array_unique($bornes));
    }
}
