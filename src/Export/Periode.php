<?php

declare(strict_types=1);

namespace App\Export;

/** Période d'un export : du et au à minuit, bornes incluses. */
final readonly class Periode
{
    public const TRENTE_JOURS = '30';
    public const MOIS = 'mois';
    public const PRECEDENT = 'precedent';
    public const PERSO = 'perso';
    private const CODES = [self::TRENTE_JOURS, self::MOIS, self::PRECEDENT, self::PERSO];
    private const NOMS_MOIS = [
        1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
    ];
    private const FORMAT_JOUR = 'Y-m-d';

    private function __construct(
        public \DateTimeImmutable $du,
        public \DateTimeImmutable $au,
    ) {
    }

    /** Le code demandé s'il est connu, sinon les 30 derniers jours. */
    public static function code(string $code): string
    {
        return in_array($code, self::CODES, true) ? $code : self::TRENTE_JOURS;
    }

    /** @throws ErreurPeriode quand les dates personnalisées sont inutilisables */
    public static function depuis(string $code, ?string $du, ?string $au, \DateTimeImmutable $maintenant): self
    {
        $jour = $maintenant->setTime(0, 0);

        return match (self::code($code)) {
            self::TRENTE_JOURS => new self($jour->modify('-29 days'), $jour),
            self::MOIS => self::moisDe($jour),
            self::PRECEDENT => self::moisDe($jour->modify('first day of previous month')),
            self::PERSO => self::personnalisee($du, $au),
        };
    }

    /** @return array<string, string> code => libellé */
    public static function libelles(\DateTimeImmutable $maintenant): array
    {
        return [
            self::TRENTE_JOURS => '30 derniers jours',
            self::MOIS => sprintf('Ce mois (%s)', self::nomMois($maintenant)),
            self::PRECEDENT => sprintf('Mois précédent (%s)', self::nomMois($maintenant->modify('first day of previous month'))),
            self::PERSO => 'Dates personnalisées',
        ];
    }

    public function contient(\DateTimeImmutable $date): bool
    {
        $jour = $date->format(self::FORMAT_JOUR);

        return $jour >= $this->du->format(self::FORMAT_JOUR) && $jour <= $this->au->format(self::FORMAT_JOUR);
    }

    public function suffixe(): string
    {
        return $this->du->format(self::FORMAT_JOUR).'-au-'.$this->au->format(self::FORMAT_JOUR);
    }

    private static function moisDe(\DateTimeImmutable $jour): self
    {
        return new self($jour->modify('first day of this month'), $jour->modify('last day of this month'));
    }

    private static function personnalisee(?string $du, ?string $au): self
    {
        $debut = self::lire($du);
        $fin = self::lire($au);
        if (null === $debut || null === $fin) {
            throw new ErreurPeriode('Choisissez une date de début et une date de fin.');
        }
        if ($debut > $fin) {
            throw new ErreurPeriode('La date de début doit précéder la date de fin.');
        }

        return new self($debut, $fin);
    }

    /** Date « AAAA-MM-JJ » existante (le 31 février est refusé), sinon null. */
    private static function lire(?string $saisie): ?\DateTimeImmutable
    {
        if (null === $saisie || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/D', $saisie)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!'.self::FORMAT_JOUR, $saisie);

        return false !== $date && $date->format(self::FORMAT_JOUR) === $saisie ? $date : null;
    }

    private static function nomMois(\DateTimeImmutable $date): string
    {
        return self::NOMS_MOIS[(int) $date->format('n')].' '.$date->format('Y');
    }
}
