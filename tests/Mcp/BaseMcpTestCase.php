<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Bibliotheque\Metier;
use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\Echange;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\StatutCandidature;
use App\Mcp\Proposition\PropositionEcriture;
use App\Profil\Profil;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use App\Recherche\Recherche;
use App\Tests\Profil\ProfilTest;
use App\Tests\Support\BaseDeDonneesTestCase;

/** Base des tests du serveur MCP : base en mémoire, données fictives (« Camille Exemple », « Acme Exemple »), outils pris dans le conteneur. */
abstract class BaseMcpTestCase extends BaseDeDonneesTestCase
{
    /** @template T of object @param class-string<T> $classe @return T */
    protected function service(string $classe): object
    {
        return self::getContainer()->get($classe);
    }

    /** @return array<string, mixed> */
    protected function json(string $sortie): array
    {
        $donnees = json_decode($sortie, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($donnees);

        return $donnees;
    }

    protected function profilCamille(): Profil
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());
        $this->em->persist($profil);
        $this->em->flush();

        return $profil;
    }

    protected function candidatureAcme(StatutCandidature $statut = StatutCandidature::AEnvoyer, ?\DateTimeImmutable $relance = null): Candidature
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = 'Acme Exemple';
        $donnees->intitule = 'Architecte IA';
        $donnees->statut = $statut;
        $donnees->relancePrevue = $relance;

        return $this->service(MiseAJourCandidature::class)->creer($donnees);
    }

    protected function rechercheRemote(): Recherche
    {
        $recherche = new Recherche();
        $recherche->setIntitules(['Architecte IA']);
        $this->em->persist($recherche);
        $this->em->flush();

        return $recherche;
    }

    /** Ce que les outils d'écriture ne doivent jamais changer : profil, candidatures et échanges, recherches, métiers. @return array<string, mixed> */
    protected function instantane(): array
    {
        $this->em->clear();
        $profil = $this->em->find(Profil::class, Profil::ID_UNIQUE);

        return [
            'profil' => null === $profil ? null : (new ProfilExporteur())->exporter($profil),
            'candidatures' => array_map(static fn (Candidature $c): array => [$c->getId(), $c->getEntreprise(), $c->getStatut()->value, $c->getRelancePrevue()?->format('Y-m-d'), $c->getEchanges()->count()], $this->em->getRepository(Candidature::class)->findAll()),
            'echanges' => $this->em->getRepository(Echange::class)->count([]),
            'recherches' => array_map(static fn (Recherche $r): array => [$r->getId(), $r->getIntitules(), $r->isRemote(), $r->getVille(), $r->isActive()], $this->em->getRepository(Recherche::class)->findAll()),
            'metiers' => array_map(static fn (Metier $m): string => $m->getLibelle(), $this->em->getRepository(Metier::class)->findAll()),
        ];
    }

    /** @param array<string, mixed> $reponse réponse d'un outil proposer_* */
    protected function proposition(array $reponse): PropositionEcriture
    {
        $this->em->clear();
        $proposition = $this->em->find(PropositionEcriture::class, $reponse['proposition_id']);
        self::assertInstanceOf(PropositionEcriture::class, $proposition);

        return $proposition;
    }

    protected function nombrePropositions(): int
    {
        return $this->em->getRepository(PropositionEcriture::class)->count([]);
    }
}
