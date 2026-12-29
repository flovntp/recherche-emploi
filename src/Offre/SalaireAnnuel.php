<?php

declare(strict_types=1);

namespace App\Offre;

use App\Devise\ConvertisseurEuros;
use App\Offre\Source\TexteSalaire;

/**
 * Le salaire d'une offre ramené à l'année, dans sa devise : ses montants enregistrés, sinon ceux lus dans son texte libre
 * (« $75k - $95k », « $14 - $20/hour »). L'affichage et le filtre de salaire passent tous deux par ici.
 */
final readonly class SalaireAnnuel
{
    private const CODES = 'EUR|USD|CAD|AUD|NZD|SGD|GBP|CHF|SEK|NOK|DKK|PLN|CZK|INR|JPY|BRL';
    private const DEVISE = 'euros?|'.self::CODES.'|(?:US|CA|C|A)?\$|€|£';
    private const SYMBOLES = ['EURO' => 'EUR', 'EUROS' => 'EUR', '€' => 'EUR', '£' => 'GBP', '$' => 'USD', 'US$' => 'USD', 'CA$' => 'CAD', 'C$' => 'CAD', 'A$' => 'AUD'];
    /** Pas de lettre avant une devise, sauf le « k » des milliers (« 60k€ ») ; « HK$ » n'est pas le dollar américain. */
    private const AVANT_DEVISE = '(?<![a-jl-zà-ÿ])(?<!hk)';
    /** Un montant : milliers séparés ou non, deux décimales au plus, « k » facultatif. */
    private const MONTANT = '/(\d{1,3}(?:[ \x{A0}\x{202F}.,]\d{3})+(?!\d)|\d+)([.,]\d{1,2}(?!\d))?\s*(k(?=\P{L}|$|'.self::CODES.'))?/iu';
    /** Entre les deux montants d'une fourchette : un séparateur et, au plus, la devise (« $100k + 401k » n'en est pas une). */
    private const ENTRE = '/^\s*(?:'.self::DEVISE.')?\s*(?:[-–—]|à|to|et|and)\s*(?:'.self::DEVISE.')?\s*$/iu';
    private const PERIODES = [
        'hourly' => '/\b(?:hour|hourly|heure|horaire|hr)\b|\/\s*h\b/iu',
        'daily' => '/\b(?:day|daily|jour|journalier|tjm)\b/iu',
        'weekly' => '/\b(?:week|weekly|semaine)\b/iu',
        'monthly' => '/\b(?:month|monthly|mois|mensuel)\b/iu',
    ];
    /** Une source qui écrit « par an » ou « annuelle » est crue, même pour un petit montant (temps partiel). */
    private const ANNUEL_ECRIT = '/(?:\/\s*|\bpar )an(?:née)?\b|\bannuel\p{L}*|\b(?:annual|annum|yearly|year)\b/iu';
    /** L'appli ajoutait elle-même ce « par an » aux montants chiffrés d'Adzuna, qui n'en disait rien. */
    private const AJOUT_ADZUNA = ' € brut/an';

    /** @param ?string $periode période d'origine (hourly, daily, weekly, monthly), null si le salaire était déjà annuel */
    public function __construct(public ?int $min = null, public ?int $max = null, public ?string $devise = null, public ?string $periode = null)
    {
    }

    public static function de(Offre $offre): self
    {
        $texte = (string) $offre->getSalaireTexte();
        $annonce = $offre->getIntitule().' '.($offre->getTexteComplet() ?? $offre->getDescription());
        if (null === $offre->getSalaireMin() && null === $offre->getSalaireMax()) {
            return self::lire($texte)->periodeDevinee($texte, $annonce);
        }

        return (new self($offre->getSalaireMin(), $offre->getSalaireMax(), $offre->getSalaireDevise() ?? self::devise($texte), self::periode($texte)))
            ->periodeDevinee(str_replace(self::AJOUT_ADZUNA, ' €', $texte), $annonce);
    }

    /**
     * Des euros sans période, trop bas pour une année : ramenés à l'année selon la période devinée, ou vidés si rien ne la
     * dit (l'affichage garde alors le texte d'origine). Les autres devises restent telles quelles : les seuils sont en euros.
     */
    private function periodeDevinee(string $texte, string $annonce): self
    {
        $montant = $this->max ?? $this->min;
        if (null !== $this->periode || null === $montant || ConvertisseurEuros::EURO !== $this->devise || 1 === preg_match(self::ANNUEL_ECRIT, $texte)) {
            return $this;
        }
        $periode = PeriodeSalaire::deviner($montant, $annonce);

        return match ($periode) {
            PeriodeSalaire::Annuelle => $this,
            PeriodeSalaire::Inconnue => new self(),
            default => new self(
                TexteSalaire::versAnnuel($this->min, $periode->code()),
                TexteSalaire::versAnnuel($this->max, $periode->code()),
                $this->devise,
                $periode->code(),
            ),
        };
    }

    /** Vide si le texte ne donne pas, sans ambiguïté, un montant ou une fourchette et sa devise. */
    public static function lire(string $texte): self
    {
        $devise = self::devise($texte);
        $nombre = (int) preg_match_all(self::MONTANT, $texte, $trouves, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        if (null === $devise || $nombre < 1 || $nombre > 2 || (2 === $nombre && !self::estUneFourchette($texte, $trouves))) {
            return new self();
        }
        $periode = self::periode($texte);
        [$min, $max] = [$trouves[0], $trouves[$nombre - 1]];
        // « 50-60 k€ » : le « k » du second montant vaut aussi pour le premier.
        $enMilliers = self::aUnK($max) && !self::aUnK($min) && self::nombre($min) < 1000;

        return new self(
            TexteSalaire::versAnnuel(self::nombre($min) * ($enMilliers ? 1000 : 1), $periode),
            TexteSalaire::versAnnuel(self::nombre($max), $periode),
            $devise,
            $periode,
        );
    }

    /** Code ISO de la devise du texte. Un code écrit l'emporte sur un symbole (« $80k CAD ») ; « $ » seul : dollar américain. */
    private static function devise(string $texte): ?string
    {
        if (1 === preg_match('/'.self::AVANT_DEVISE.'(?:'.self::CODES.')(?!\p{L})/iu', $texte, $code)) {
            return strtoupper($code[0]);
        }
        if (1 === preg_match('/'.self::AVANT_DEVISE.'(?:'.self::DEVISE.')(?!\p{L})/iu', $texte, $symbole)) {
            return self::SYMBOLES[mb_strtoupper($symbole[0])] ?? null;
        }

        return null;
    }

    private static function periode(string $texte): ?string
    {
        foreach (self::PERIODES as $periode => $motif) {
            if (1 === preg_match($motif, $texte)) {
                return $periode;
            }
        }

        return null;
    }

    /** @param list<array<int, array{string, int}>> $trouves les deux montants, avec leur position en octets */
    private static function estUneFourchette(string $texte, array $trouves): bool
    {
        $debut = $trouves[0][0][1] + \strlen($trouves[0][0][0]);

        return 1 === preg_match(self::ENTRE, substr($texte, $debut, $trouves[1][0][1] - $debut));
    }

    /** @param array<int, array{string, int}> $montant */
    private static function aUnK(array $montant): bool
    {
        return '' !== ($montant[3][0] ?? '');
    }

    /** @param array<int, array{string, int}> $montant */
    private static function nombre(array $montant): float
    {
        $entier = (string) preg_replace('/\D/', '', $montant[1][0]);
        $decimales = str_replace(',', '.', $montant[2][0] ?? '');

        return (float) ($entier.$decimales) * (self::aUnK($montant) ? 1000 : 1);
    }
}
