<?php

declare(strict_types=1);

namespace App\Offre;

/**
 * Période d'un montant en euros donné sans la dire. Adzuna envoie « 510 » pour un tarif journalier et « 2900 » pour un
 * salaire mensuel, sans unité : les lire comme annuels afficherait « 0,5 k€/an ».
 */
enum PeriodeSalaire
{
    case Annuelle;
    case Mensuelle;
    case Journaliere;
    case Horaire;
    /** Trop bas pour une année, et rien ne dit la période (510 € : une journée de freelance ou un mois de stage ?). */
    case Inconnue;

    private const ANNUEL_MIN = 10000;
    private const MENSUEL_MIN = 1500;
    private const JOURNALIER_MIN = 100;
    private const HORAIRE_MIN = 10;
    /** Au-delà, « 45 » peut aussi vouloir dire 45 k€ par an. */
    private const HORAIRE_MAX = 30;
    private const INDICE_JOUR = '/\b(?:tjm|(?:taux|tarif) journalier|free-?lances?)\b|(?:€|\beuros?)\s*(?:\/|par)\s*jour\b/iu';

    /** @param string $annonce intitulé et texte de l'annonce, où chercher « TJM », « freelance », « € par jour »… */
    public static function deviner(float $montant, string $annonce = ''): self
    {
        return match (true) {
            $montant >= self::ANNUEL_MIN => self::Annuelle,
            $montant >= self::MENSUEL_MIN => self::Mensuelle,
            $montant >= self::JOURNALIER_MIN => 1 === preg_match(self::INDICE_JOUR, $annonce) ? self::Journaliere : self::Inconnue,
            $montant >= self::HORAIRE_MIN && $montant <= self::HORAIRE_MAX => self::Horaire,
            default => self::Inconnue,
        };
    }

    /** La période telle que l'attendent TexteSalaire et SalaireAnnuel ; null si le montant est déjà annuel, ou inconnue. */
    public function code(): ?string
    {
        return match ($this) {
            self::Mensuelle => 'monthly',
            self::Journaliere => 'daily',
            self::Horaire => 'hourly',
            self::Annuelle, self::Inconnue => null,
        };
    }
}
