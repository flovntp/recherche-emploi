<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Configuration\CoffreSecrets;
use App\Mcp\Outil\OutilsOffres;
use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Outil\OutilsRecherche;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Outil\OutilsSuiviLecture;
use App\Mcp\Serveur\ConstructeurServeur;
use Mcp\Server\Exception\ToolCallException;

/** Aucun secret ne sort par un outil (réponses et erreurs), et une proposition qui en contient un est refusée. */
final class SecretsMcpTest extends BaseMcpTestCase
{
    private const CLE_ADZUNA = 'cle-adzuna-fictive-0123456789';
    private const CLE_MISTRAL = 'cle-mistral-fictive-abcdef012345';
    private const JETON_IA = 'jeton-claude-fictif-9876543210';

    protected function setUp(): void
    {
        parent::setUp();
        $coffre = $this->service(CoffreSecrets::class);
        $coffre->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_ADZUNA);
        $coffre->enregistrer(CoffreSecrets::MISTRAL_API_KEY, self::CLE_MISTRAL);
        $coffre->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, self::JETON_IA);
    }

    /** @return list<string> */
    private static function secrets(): array
    {
        return [self::CLE_ADZUNA, self::CLE_MISTRAL, self::JETON_IA];
    }

    private static function aucunSecret(string $texte): void
    {
        foreach (self::secrets() as $secret) {
            self::assertStringNotContainsString($secret, $texte);
        }
    }

    public function testUnePropositionQuiContientUneCleConnueEstRefusee(): void
    {
        $outil = $this->service(OutilsSuiviEcriture::class);
        $essais = [
            fn () => $outil->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', notes: 'ma clé : '.self::CLE_ADZUNA),
            fn () => $outil->proposerCandidature(entreprise: self::JETON_IA, poste: 'Architecte IA'),
            fn () => $this->service(OutilsProfil::class)->proposerModificationProfil(accroche: 'Ma clé '.self::CLE_MISTRAL),
            fn () => $this->service(OutilsRecherche::class)->proposerRecherche(intitules: [self::CLE_ADZUNA]),
        ];

        foreach ($essais as $essai) {
            try {
                $essai();
                self::fail('Une proposition contenant un secret doit être refusée.');
            } catch (ToolCallException $e) {
                self::assertStringContainsString('Réglages', $e->getMessage());
                self::aucunSecret($e->getMessage());
            }
        }
        self::assertSame(0, $this->nombrePropositions());
    }

    public function testLesErreursNeMontrentAucunSecret(): void
    {
        $candidature = $this->candidatureAcme();
        $outil = $this->service(OutilsSuiviEcriture::class);

        foreach ([
            fn () => $outil->proposerEchange((int) $candidature->getId(), self::CLE_ADZUNA),
            fn () => $outil->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', date_envoi: self::CLE_ADZUNA),
            fn () => $this->service(OutilsOffres::class)->chercherOffres(lieu: self::JETON_IA),
        ] as $essai) {
            try {
                $essai();
                self::fail('Ces appels doivent échouer.');
            } catch (ToolCallException $e) {
                self::aucunSecret($e->getMessage());
            }
        }
    }

    public function testUneValeurSecreteDejaEnBaseEstMasqueeALaLecture(): void
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = 'Acme Exemple';
        $donnees->intitule = 'Architecte IA';
        $donnees->notes = 'Collée par erreur : '.self::CLE_ADZUNA.' et '.self::CLE_MISTRAL;
        $candidature = $this->service(MiseAJourCandidature::class)->creer($donnees);
        $outil = $this->service(OutilsSuiviLecture::class);

        $detail = $outil->lireCandidature((int) $candidature->getId());
        $liste = $outil->listerCandidatures(texte: 'Acme');

        self::aucunSecret($detail);
        self::aucunSecret($liste);
        self::assertStringContainsString('•••', $detail);
        self::assertSame('Acme Exemple', $this->json($detail)['entreprise']);
    }

    public function testAucunOutilNExposeDeReglageNiNAppliqueDeProposition(): void
    {
        $noms = $this->service(ConstructeurServeur::class)->noms();

        self::assertSame([
            'chercher_offres', 'lire_candidature', 'lire_profil', 'lister_bibliotheque', 'lister_candidatures', 'lister_recherches',
            'proposer_candidature', 'proposer_echange', 'proposer_metier', 'proposer_mise_a_jour_candidature', 'proposer_modification_profil', 'proposer_recherche',
            'relances_dues', 'tableau_de_bord',
        ], $noms);
        foreach ($noms as $nom) {
            self::assertDoesNotMatchRegularExpression('/reglage|secret|jeton|token|cle|appliquer|annuler|confirmer|supprimer/i', $nom);
        }
    }
}
