<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Configuration\CoffreSecrets;
use App\Discussion\Conversations;
use App\Discussion\HistoriqueDiscussion;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\FournisseurMcpFactice;
use App\Tests\Support\NavigateurTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Base des tests du contexte d'offre dans la discussion (vus du navigateur) : un profil, une offre « Acme » avec son CV adapté
 * et sa lettre, et des aides pour poser le contexte, écrire à l'IA et lire ce que l'IA a reçu. Données fictives seulement.
 */
abstract class BaseContexteOffreTestCase extends NavigateurTestCase
{
    use LitConversations;

    protected const OUVERTURE = '<contexte_offre>';
    protected const FERMETURE = '</contexte_offre>';
    protected const LETTRE = "Madame, Monsieur,\n\nMa lettre fictive pour Acme.\n\nCordialement,";
    protected const INSTRUCTIONS = 'Insister sur Symfony et rester sobre.';
    protected const RESUME = 'Profil solide pour Acme.';
    protected const FIN_DU_CONTEXTE = "L'utilisateur ne parle plus de cette offre, de cette candidature ni de cette page en particulier.";

    protected Metier $metier;
    protected Offre $offre;
    protected VarianteCv $variante;

    protected function creerFournisseur(): FournisseurFactice
    {
        return new FournisseurMcpFactice();
    }

    protected function claude(): FournisseurMcpFactice
    {
        \assert($this->ia instanceof FournisseurMcpFactice);

        return $this->ia;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->metier = $this->metierPret();
        $this->offre = $this->offreAvecAnnonce('Développeur PHP senior', 'Acme', '1', 'Vous développez des API PHP chez Acme.');
        $this->variante = $this->varianteDe($this->offre);
    }

    protected function offreAvecAnnonce(string $intitule, string $entreprise, string $id, string $description): Offre
    {
        $brute = new OffreBrute('jobicy', $id, $intitule, $entreprise, remote: true, url: 'https://exemple.test/annonce/'.$id, description: $description);

        return static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0];
    }

    /** Le CV adapté et la lettre de cette offre (consomme une réponse de l'IA factice). */
    protected function varianteDe(Offre $offre, string $lettre = self::LETTRE, string $instructions = self::INSTRUCTIONS): VarianteCv
    {
        $this->reponsesIa([BibliothequeCvTest::reponseVariante($lettre)]);
        // Doctrine est vidé entre deux requêtes : le métier et l'offre sont relus, ceux du test sont détachés.
        $metier = $this->em()->find(Metier::class, $this->metier->getId());
        $offre = $this->em()->find(Offre::class, $offre->getId());
        self::assertNotNull($metier);
        self::assertNotNull($offre);

        return $this->variante($metier, $offre, $instructions);
    }

    protected function avecConcordance(Offre $offre): void
    {
        $analyse = new AnalyseConcordance($offre, new \DateTimeImmutable('2026-12-27 10:00:00'));
        $analyse->remplacer(77, [['libelle' => 'PHP', 'preuve' => 'Dix ans de PHP']], [['libelle' => 'Kubernetes', 'raison' => 'Absent du profil']], [], 'empreinte', new \DateTimeImmutable('2026-12-27 10:00:00'), self::RESUME);
        $this->em()->persist($analyse);
        $this->em()->flush();
    }

    protected function jetonDiscussion(): string
    {
        return (string) $this->client->request('GET', '/discussion')->filter('input[name="_token"]')->first()->attr('value');
    }

    protected function panneau(): Crawler
    {
        return $this->client->request('GET', '/discussion');
    }

    /** @param array<string, string> $champs */
    protected function envoyerADiscussion(string $suite, array $champs = [], ?string $jeton = null): void
    {
        $this->client->request('POST', '/discussion'.$suite, $champs + ['_token' => $jeton ?? $this->jetonDiscussion()]);
    }

    protected function poserContexte(?VarianteCv $variante = null, ?string $jeton = null): void
    {
        $this->envoyerADiscussion('/contexte', ['variante' => (string) ($variante ?? $this->variante)->getId()], $jeton);
    }

    protected function retirerContexte(?string $jeton = null): void
    {
        $this->envoyerADiscussion('/contexte/retirer', [], $jeton);
    }

    protected function ecrire(string $message = 'Que penses-tu de ma lettre ?'): void
    {
        $this->envoyerADiscussion('/message', ['message' => $message]);
    }

    protected function reessayer(): void
    {
        $this->envoyerADiscussion('/reessayer');
    }

    protected function nouvelleDiscussion(): void
    {
        $this->envoyerADiscussion('/nouvelle');
    }

    protected function historique(): HistoriqueDiscussion
    {
        return new HistoriqueDiscussion($this->em(), new MockClock('2026-12-27 10:00:00'), static::getContainer()->get(CoffreSecrets::class), new Conversations($this->em()));
    }

    protected function connexionDiscussion(): Connection
    {
        return $this->em()->getConnection();
    }

    /** Ouvre cette conversation (elle devient la courante). */
    protected function ouvrirConversation(int $id, ?string $jeton = null): void
    {
        $this->envoyerADiscussion('/conversations/'.$id.'/ouvrir', [], $jeton);
    }

    protected function supprimerConversation(int $id, ?string $jeton = null): void
    {
        $this->envoyerADiscussion('/conversations/'.$id.'/supprimer', [], $jeton);
    }

    /** @return array{variante_id: ?string, contexte_envoye: ?string} l'état du contexte de la conversation courante en base (tout à null sans session) */
    protected function etatContexte(): array
    {
        $ligne = $this->em()->getConnection()->fetchAssociative('SELECT variante_id, contexte_envoye FROM discussion_session ORDER BY rang DESC, id DESC LIMIT 1');

        return false === $ligne ? ['variante_id' => null, 'contexte_envoye' => null] : $ligne;
    }

    protected function poserSujet(string $sujet, ?string $jeton = null): void
    {
        $this->envoyerADiscussion('/contexte', ['sujet' => $sujet], $jeton);
    }

    /** Le sujet en base (null sans session ou sans sujet). */
    protected function sujetEnBase(): ?string
    {
        $sujet = $this->em()->getConnection()->fetchOne('SELECT sujet FROM discussion_session ORDER BY rang DESC, id DESC LIMIT 1');

        return false === $sujet ? null : $sujet;
    }

    /** Rôle et texte de la dernière ligne du fil (null si le fil est vide). @return array{0: string, 1: string}|null */
    protected function derniereLigne(): ?array
    {
        $messages = $this->historique()->messages();
        $dernier = [] === $messages ? null : $messages[array_key_last($messages)];

        return null === $dernier ? null : [$dernier->getRole()->value, $dernier->getTexte()];
    }

    /** Ce que l'IA a reçu au tour $tour (0 : le premier). */
    protected function recu(int $tour): string
    {
        return $this->claude()->messages[$tour];
    }

    protected function contientLeBloc(int $tour): bool
    {
        return str_contains($this->recu($tour), self::OUVERTURE);
    }

    /** @return array<string, mixed> le JSON du bloc reçu au tour $tour (échoue si le bloc est absent ou n'est pas du JSON) */
    protected function bloc(int $tour): array
    {
        $texte = $this->recu($tour);
        $debut = strpos($texte, self::OUVERTURE);
        $fin = strrpos($texte, self::FERMETURE);
        self::assertNotFalse($debut, 'le bloc est présent');
        self::assertNotFalse($fin, 'le bloc est fermé');
        $json = substr($texte, $debut + strlen(self::OUVERTURE), $fin - $debut - strlen(self::OUVERTURE));
        $donnees = json_decode($json, true);
        self::assertIsArray($donnees, 'le bloc est du JSON valide');

        return $donnees;
    }

    /** Le bloc, tel que l'IA le lit, sans échappement : pour chercher du texte dedans. */
    protected function texteDuBloc(int $tour): string
    {
        return json_encode($this->bloc($tour), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }
}
