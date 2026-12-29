<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\Candidature;
use App\Candidature\ConditionsCandidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;
use App\Devise\SalaireAffiche;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\ConvertisseurFixe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** « Freelance · Temps plein · 510 €/j » sous l'intitulé, dans la liste du suivi. Annonces fictives. */
final class ConditionsCandidatureTest extends TestCase
{
    private function texte(?Offre $offre, ?int $mensuel = null): string
    {
        $candidature = new Candidature('Acme', 'Développeur PHP', StatutCandidature::AEnvoyer, new \DateTimeImmutable('2026-12-29'));
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->remunerationMensuelle = $mensuel;
        $candidature->decrire($donnees);
        $candidature->lierOffre($offre, null);
        $conditions = new ConditionsCandidature(new SalaireAffiche(new ConvertisseurFixe(['USD' => 1.25])));

        return str_replace(["\u{A0}", "\u{202F}"], ' ', $conditions->texte($candidature));
    }

    #[DataProvider('offres')]
    public function testResumeLesConditions(string $attendu, ?string $contrat, ?string $salaire, ?string $annonce, string $intitule = 'Développeur PHP'): void
    {
        $offre = new Offre('empreinte-fictive', $intitule, new \DateTimeImmutable('2026-12-29'));
        $offre->completerAvec(new OffreBrute(source: 'jobicy', idExterne: '1', intitule: $intitule, contrat: $contrat, salaireTexte: $salaire, texteComplet: $annonce));

        self::assertSame($attendu, $this->texte($offre));
    }

    /** @return iterable<string, array{0: string, 1: ?string, 2: ?string, 3: ?string, 4?: string}> attendu, contrat, salaire, annonce, intitulé */
    public static function offres(): iterable
    {
        yield 'tout est donné' => ['Freelance · Temps plein · 510 €/j', 'Freelance', '510 €/jour', 'Mission à temps plein.'];
        yield 'salaire annuel' => ['CDI · Temps plein · 45 – 55 k€/an', 'CDI', '45 - 55 k€/an', 'Poste à temps complet.'];
        yield 'salaire mensuel' => ['CDI · 2 900 €/mois', 'CDI', '2 900 €/mois', null];
        yield 'annonce collée sans IA' => ['Freelance · Temps plein · 510 €/j', null, null, "Freelance\nTemps plein\nTJM : 510 €"];
        yield 'fourchette de TJM dans le texte' => ['Freelance · 400 – 510 €/j', null, null, 'Mission freelance, 400 à 510 € par jour.'];
        yield 'taux journalier entre parenthèses' => ['Freelance · 510 €/j', null, null, 'Taux journalier (TJM): 510'];
        yield 'TJM sans montant, suivi d\'une année' => ['Freelance', null, null, 'TJM selon profil, début 2027.'];
        yield 'mission freelance rangée en CDD par Adzuna' => ['Freelance · 510 €/j', 'CDD', '510 €/jour', 'Taux journalier (TJM): 510'];
        yield 'contrat anglophone payé au jour' => ['Freelance · 510 €/j', 'Contrat', '510 €/jour', null];
        yield 'vrai CDD payé au jour' => ['CDD · 150 €/j', 'CDD', '150 €/jour', 'Remplacement de deux mois.'];
        yield 'le temps donné comme contrat' => ['CDI · Temps plein', 'Temps plein', null, 'Contrat CDI.'];
        yield 'temps seul' => ['Temps partiel', 'Temps partiel', null, null];
        yield 'code France Travail' => ['Intérim', 'MIS', null, null];
        yield 'contrat dans l\'intitulé' => ['CDI', null, null, null, 'Développeur PHP (CDI)'];
        yield 'plusieurs contrats possibles' => ['', null, null, 'CDI ou freelance, à temps plein ou à temps partiel.'];
        yield 'salaire illisible gardé tel quel' => ['CDI · Selon profil', 'CDI', 'Selon profil', null];
        yield 'rien de connu' => ['', null, null, 'Vous développez des API PHP.'];
    }

    public function testSansOffreIlResteLaRemunerationSaisie(): void
    {
        self::assertSame('3 200 €/mois', $this->texte(null, 3200));
        self::assertSame('', $this->texte(null));
    }
}
