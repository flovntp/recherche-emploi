<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\PropositionEcriture;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\DataProvider;

/** Une candidature liée à une offre ne laisse pas l'IA changer entreprise, poste, lien, source ni localisation. */
final class ChampsVerrouillesOffreLieeTest extends BaseMcpTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function champsVerrouilles(): iterable
    {
        yield 'entreprise' => ['entreprise', 'Globex Exemple'];
        yield 'poste' => ['poste', 'Chef de projet'];
        yield 'lien de l\'offre' => ['lien_offre', 'https://exemple.test/autre'];
        yield 'source' => ['source', 'Réseau'];
        yield 'localisation' => ['localisation', 'Lyon'];
    }

    private function candidatureLiee(): Candidature
    {
        $candidature = $this->candidatureAcme();
        [$offre] = $this->offresEnregistrees(1);
        $candidature->lierOffre($offre, null);
        $this->em->flush();

        return $candidature;
    }

    /** @param array<string, mixed> $champs */
    private function proposer(int $id, array $champs): string
    {
        return $this->service(OutilsSuiviEcriture::class)->proposerMiseAJourCandidature(...['id' => $id] + $champs);
    }

    #[DataProvider('champsVerrouilles')]
    public function testLOutilRefuseUnChampVerrouilleQuandUneOffreEstLiee(string $champ, string $valeur): void
    {
        $id = (int) $this->candidatureLiee()->getId();
        $avant = $this->instantane();

        try {
            $this->proposer($id, [$champ => $valeur]);
            self::fail('Le champ « '.$champ.' » doit être refusé pour une candidature liée à une offre.');
        } catch (ToolCallException $e) {
            self::assertStringContainsStringIgnoringCase('offre', $e->getMessage());
        }

        self::assertSame(0, $this->nombrePropositions(), 'refusé, pas une proposition ignorée en silence');
        self::assertSame($avant, $this->instantane());
    }

    public function testLOutilRefuseLeChampVerrouilleMemeAvecUnChampPermis(): void
    {
        $id = (int) $this->candidatureLiee()->getId();

        $this->expectException(ToolCallException::class);

        $this->proposer($id, ['entreprise' => 'Globex Exemple', 'notes' => 'Appel prévu.']);
    }

    public function testLOutilAccepteLesChampsLibresQuandUneOffreEstLiee(): void
    {
        $id = (int) $this->candidatureLiee()->getId();

        $reponse = $this->json($this->proposer($id, ['notes' => 'Appel prévu mardi.', 'contact' => 'Camille Exemple']));

        self::assertSame(1, $this->nombrePropositions());
        self::assertArrayHasKey('proposition_id', $reponse);
    }

    #[DataProvider('champsVerrouilles')]
    public function testLOutilAccepteLesCinqChampsSansOffre(string $champ, string $valeur): void
    {
        $id = (int) $this->candidatureAcme()->getId();

        $reponse = $this->json($this->proposer($id, [$champ => $valeur]));

        self::assertArrayHasKey('proposition_id', $reponse);
        self::assertSame(1, $this->nombrePropositions());
    }

    #[DataProvider('champsVerrouilles')]
    public function testLOutilAccepteLesCinqChampsQuandLOffreEstAjouteeALaMain(string $champ, string $valeur): void
    {
        $candidature = $this->candidatureAcme();
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->annonce = 'Texte fictif de l\'annonce collée.';
        $this->service(MiseAJourCandidature::class)->modifier($candidature, $donnees);

        $reponse = $this->json($this->proposer((int) $candidature->getId(), [$champ => $valeur]));

        self::assertArrayHasKey('proposition_id', $reponse);
        self::assertSame(1, $this->nombrePropositions());
    }

    public function testUneAnciennePropositionEnAttenteNeContournePasLeVerrou(): void
    {
        $candidature = $this->candidatureAcme();
        $id = (int) $candidature->getId();
        $reponse = $this->json($this->proposer($id, ['entreprise' => 'Globex Exemple']));
        [$offre] = $this->offresEnregistrees(1);
        $this->em->find(Candidature::class, $id)->lierOffre($offre, null);
        $this->em->flush();

        $resultat = $this->service(AppliqueurPropositions::class)->appliquer($this->em->find(PropositionEcriture::class, (int) $reponse['proposition_id']));

        self::assertSame(0, $resultat->nombre(EtatElement::Appliquee));
        $this->em->clear();
        self::assertSame('Acme Exemple', $this->em->find(Candidature::class, $id)->getEntreprise());
    }
}
