<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Bibliotheque\ContenuCv;
use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\StatutCandidature;
use App\Mcp\Outil\OutilsBibliotheque;
use App\Mcp\Outil\OutilsOffres;
use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Outil\OutilsRecherche;
use App\Mcp\Outil\OutilsSuiviLecture;
use App\Offre\Offre;
use Mcp\Server\Exception\ToolCallException;

/** Les outils de lecture rendent les bonnes données, bornées, sans contenu de PDF. */
final class OutilsLectureTest extends BaseMcpTestCase
{
    private function offre(string $id, string $intitule, string $entreprise, bool $remote = true): Offre
    {
        $offre = new Offre('empreinte-'.$id, $intitule, new \DateTimeImmutable('2026-12-20'));
        $offre->completerAvec(self::brute('remotive', $id, $intitule, $entreprise, null, $remote));
        $this->em->persist($offre);
        $this->em->flush();

        return $offre;
    }

    public function testLireProfilRendLIdentiteEtLesNumerosDExperience(): void
    {
        $profil = $this->profilCamille();

        $donnees = $this->json($this->service(OutilsProfil::class)->lireProfil());

        self::assertSame('Camille Exemple', $donnees['identite']['nom']);
        self::assertSame('Exempleville', $donnees['identite']['ville']);
        self::assertSame($profil->getExperiences()->first()->getId(), $donnees['experiences'][0]['id']);
        self::assertSame('Acme', $donnees['experiences'][0]['entreprise']);
        self::assertSame(['PHP', 'Doctrine'], $donnees['competences']);
        self::assertFalse($donnees['profil_vide']);
        self::assertArrayNotHasKey('cvTexte', $donnees);
    }

    public function testLireProfilVideNeCreeRien(): void
    {
        $donnees = $this->json($this->service(OutilsProfil::class)->lireProfil());

        self::assertTrue($donnees['profil_vide']);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM profil'));
    }

    public function testListerRecherches(): void
    {
        $this->rechercheRemote();

        $donnees = $this->json($this->service(OutilsRecherche::class)->listerRecherches());

        self::assertCount(1, $donnees['recherches']);
        self::assertSame(['Architecte IA'], $donnees['recherches'][0]['intitules']);
        self::assertTrue($donnees['recherches'][0]['remote']);
        self::assertTrue($donnees['recherches'][0]['active']);
    }

    public function testChercherOffresFiltreEtBorneLesResultats(): void
    {
        foreach (range(1, 5) as $n) {
            $this->offre((string) $n, 'Développeur PHP '.$n, 'Globex Exemple');
        }
        $this->offre('9', 'Architecte IA', 'Initech Exemple', false);
        $outil = $this->service(OutilsOffres::class);

        $borne = $this->json($outil->chercherOffres(texte: 'PHP', limite: 2));
        $zone = $this->json($outil->chercherOffres(lieu: 'zone'));
        $defaut = $this->json($outil->chercherOffres());

        self::assertSame(5, $borne['total_trouve']);
        self::assertSame(2, $borne['rendues']);
        self::assertCount(2, $borne['offres']);
        self::assertCount(1, $zone['offres']);
        self::assertSame('Architecte IA', $zone['offres'][0]['intitule']);
        self::assertSame(6, $defaut['total_trouve']);
        self::assertSame('Initech Exemple', $this->json($outil->chercherOffres(texte: 'Initech'))['offres'][0]['entreprise']);
    }

    public function testChercherOffresRefuseUneLimiteHorsBornesEtUnLieuInconnu(): void
    {
        $outil = $this->service(OutilsOffres::class);
        $refus = 0;
        foreach ([['limite' => OutilsOffres::LIMITE_MAX + 1], ['lieu' => 'ailleurs']] as $arguments) {
            try {
                $outil->chercherOffres(...$arguments);
                self::fail('Un argument invalide doit être refusé.');
            } catch (ToolCallException) {
                ++$refus;
            }
        }
        self::assertSame(2, $refus);
    }

    public function testListerEtLireDesCandidatures(): void
    {
        $miseAJour = $this->service(MiseAJourCandidature::class);
        $acme = $this->candidatureAcme(StatutCandidature::Envoyee);
        $this->candidatureAcme(StatutCandidature::Refusee);
        $miseAJour->ajouterEchange($acme, 'Mail de confirmation reçu.');
        $outil = $this->service(OutilsSuiviLecture::class);

        $toutes = $this->json($outil->listerCandidatures());
        $refusees = $this->json($outil->listerCandidatures(statut: StatutCandidature::Refusee));
        $limitees = $this->json($outil->listerCandidatures(limite: 1));
        $trouvees = $this->json($outil->listerCandidatures(texte: 'acme'));
        $detail = $this->json($outil->lireCandidature((int) $acme->getId()));

        self::assertSame(2, $toutes['total']);
        self::assertSame(1, $refusees['total']);
        self::assertSame('Refusée', $refusees['candidatures'][0]['statut']);
        self::assertSame(2, $limitees['total']);
        self::assertCount(1, $limitees['candidatures']);
        self::assertSame(2, $trouvees['total']);
        self::assertSame('Acme Exemple', $detail['entreprise']);
        self::assertSame('Envoyée', $detail['statut']);
        self::assertCount(2, $detail['echanges'], 'création et échange noté');
        self::assertSame('Mail de confirmation reçu.', $detail['echanges'][0]['texte']);
    }

    public function testLireUneCandidatureInconnueDonneUneErreurExplicite(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('introuvable');

        $this->service(OutilsSuiviLecture::class)->lireCandidature(404);
    }

    public function testRelancesDuesEtTableauDeBord(): void
    {
        $this->candidatureAcme(StatutCandidature::Envoyee, new \DateTimeImmutable('-3 days'));
        $this->candidatureAcme(StatutCandidature::Envoyee, new \DateTimeImmutable('+60 days'));
        $this->candidatureAcme(StatutCandidature::Refusee);
        $outil = $this->service(OutilsSuiviLecture::class);

        $relances = $this->json($outil->relancesDues());
        $chiffres = $this->json($outil->tableauDeBord());

        self::assertSame(1, $relances['total']);
        self::assertGreaterThanOrEqual(3, $relances['relances'][0]['jours_de_retard']);
        self::assertTrue($relances['relances'][0]['relance_due']);
        self::assertSame(3, $chiffres['total']);
        self::assertSame(3, $chiffres['envoyees']);
        self::assertSame(1, $chiffres['refus']);
        self::assertSame(1, $chiffres['relances_dues']);
        self::assertSame(33, $chiffres['taux_reponse_pct'], 'une réponse (le refus) sur trois candidatures envoyées');
        self::assertSame(2, $chiffres['par_statut']['Envoyée']);
        self::assertCount(8, $chiffres['envoyees_par_semaine']);
    }

    public function testTableauDeBordSansCandidatureRendDesTauxNuls(): void
    {
        $chiffres = $this->json($this->service(OutilsSuiviLecture::class)->tableauDeBord());

        self::assertSame(0, $chiffres['total']);
        self::assertNull($chiffres['taux_reponse_pct']);
        self::assertNull($chiffres['taux_entretien_pct']);
    }

    public function testListerBibliothequeNeRendJamaisLeContenuDesCv(): void
    {
        $offre = $this->offre('1', 'Architecte IA senior', 'Globex Exemple');
        $metier = new Metier('Architecte IA', 'architecte-ia', new \DateTimeImmutable('2026-12-20'));
        $variante = new VarianteCv($metier, $offre, new \DateTimeImmutable('2026-12-21'));
        $variante->remplacer(new ContenuCv('Titre', 'Accroche secrète du CV', [], [], [], []), 'Lettre secrète', 'français', new \DateTimeImmutable('2026-12-21'));
        $this->em->persist($metier);
        $this->em->persist($variante);
        $this->em->flush();

        $sortie = $this->service(OutilsBibliotheque::class)->listerBibliotheque();
        $donnees = $this->json($sortie);

        self::assertSame('Architecte IA', $donnees['metiers'][0]['libelle']);
        self::assertFalse($donnees['metiers'][0]['cv_de_base']);
        self::assertSame('Architecte IA senior', $donnees['metiers'][0]['variantes'][0]['offre']);
        self::assertSame('français', $donnees['metiers'][0]['variantes'][0]['langue']);
        self::assertStringNotContainsString('secrète', $sortie);
    }
}
