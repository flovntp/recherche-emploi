<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Devise\SalaireAffiche;
use App\Offre\Offre;
use App\Offre\SalaireAnnuel;
use App\Offre\TarifJournalier;

/**
 * La ligne « Freelance · Temps plein · 510 €/j » de la liste du suivi, d'après l'offre liée : ses champs d'abord, puis le
 * texte de l'annonce quand il est sans ambiguïté. Ce qu'on ne sait pas n'est pas écrit.
 */
final class ConditionsCandidature
{
    private const SEPARATEUR = ' · ';
    private const FREELANCE = 'Freelance';
    /** Codes de France Travail, seuls à ne pas se lire tels quels. */
    private const CODES = ['MIS' => 'Intérim', 'SAI' => 'Saisonnier', 'LIB' => self::FREELANCE];
    private const CONTRATS_ECRITS = [
        'CDI' => '/\bCDI\b/u',
        'CDD' => '/\bCDD\b/u',
        self::FREELANCE => '/\b(?:free-?lances?|TJM)\b/iu',
        'Intérim' => '/\bint[ée]rim\b/iu',
    ];
    private const TEMPS_ECRITS = [
        'Temps plein' => '/\btemps (?:plein|complet)\b|\bfull[- ]time\b/iu',
        'Temps partiel' => '/\btemps partiel\b|\bmi-temps\b|\bpart[- ]time\b/iu',
    ];

    public function __construct(private readonly SalaireAffiche $salaires)
    {
    }

    /** Vide si on ne sait rien. */
    public function texte(Candidature $candidature): string
    {
        $offre = $candidature->getOffre();
        $annonce = null === $offre ? '' : $offre->getIntitule()."\n".($offre->getTexteComplet() ?? $offre->getDescription());
        $contrat = null === $offre ? null : $this->contrat($offre, $annonce);
        $temps = self::seul(self::TEMPS_ECRITS, $annonce);
        if (isset(self::TEMPS_ECRITS[(string) $contrat])) {
            // Les sites anglophones donnent « Temps plein » comme type de contrat.
            [$contrat, $temps] = [self::seul(self::CONTRATS_ECRITS, $annonce), $contrat];
        }
        $tarif = (null === $offre ? null : $this->tarif($offre, $annonce)) ?? self::mensuel($candidature->getRemunerationMensuelle());

        return implode(self::SEPARATEUR, array_filter([$contrat, $temps, $tarif], static fn (?string $partie): bool => null !== $partie && '' !== $partie));
    }

    private function contrat(Offre $offre, string $annonce): ?string
    {
        $contrat = self::CODES[$offre->getContrat() ?? ''] ?? $offre->getContrat();
        // Adzuna et les sites anglophones rangent les missions freelance sous « CDD » ou « Contrat ».
        $peutEtreFreelance = match ($contrat) {
            null, 'Contrat' => true,
            'CDD' => 1 === preg_match(self::CONTRATS_ECRITS[self::FREELANCE], $annonce),
            default => false,
        };
        if ($peutEtreFreelance && 'daily' === SalaireAnnuel::de($offre)->periode) {
            return self::FREELANCE;
        }

        return $contrat ?? self::seul(self::CONTRATS_ECRITS, $annonce);
    }

    /** Le salaire de la carte d'offre en court : « 510 €/j » pour « 510 €/jour (≈ 111 k€/an) » ; sinon le TJM écrit dans l'annonce. */
    private function tarif(Offre $offre, string $annonce): ?string
    {
        $salaire = $this->salaires->texte($offre) ?? TarifJournalier::lire($annonce);

        return null === $salaire ? null : str_replace('€/jour', '€/j', (string) preg_replace('/ \(≈ [^)]*\)$/u', '', $salaire));
    }

    private static function mensuel(?int $montant): ?string
    {
        return null === $montant || 0 === $montant ? null : number_format($montant, 0, ',', "\u{202F}")."\u{A0}€/mois";
    }

    /**
     * Le seul libellé dont le motif est dans l'annonce ; null si aucun, ou plusieurs (« CDI ou freelance »).
     *
     * @param array<string, string> $motifs
     */
    private static function seul(array $motifs, string $annonce): ?string
    {
        $trouves = array_keys(array_filter($motifs, static fn (string $motif): bool => 1 === preg_match($motif, $annonce)));

        return 1 === \count($trouves) ? $trouves[0] : null;
    }
}
