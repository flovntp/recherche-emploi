<?php

declare(strict_types=1);

namespace App\Export;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Evenement\Evenement;
use App\Evenement\EvenementRepository;
use App\Evenement\FranceTravailEvenements;
use Symfony\Component\Clock\ClockInterface;

/** Choisit, dans le suivi et les événements suivis, les démarches d'une période. */
class RassembleurDemarches
{
    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly EvenementRepository $evenements,
        private readonly ClockInterface $horloge,
    ) {
    }

    /** @param list<RubriqueExport> $rubriques */
    public function rassembler(Periode $periode, array $rubriques): Recapitulatif
    {
        $candidatures = $this->candidatures->findBy([], ['id' => 'ASC']);
        $lignes = [];
        foreach ($rubriques as $rubrique) {
            $trouvees = match ($rubrique) {
                RubriqueExport::Candidatures => array_map($this->envoi(...), $candidatures),
                RubriqueExport::Relances => array_map($this->relance(...), $candidatures),
                RubriqueExport::Entretiens => array_map($this->entretien(...), $candidatures),
                RubriqueExport::Evenements => array_map($this->evenement(...), $this->evenements->findBy(['suivi' => true], ['id' => 'ASC'])),
            };
            foreach ($trouvees as $ligne) {
                if (null !== $ligne && $periode->contient($ligne->date)) {
                    $lignes[] = $ligne;
                }
            }
        }

        return new Recapitulatif($periode, $lignes);
    }

    /** Candidatures parties mais sans date d'envoi : impossibles à situer dans une période. */
    public function envoyeesSansDate(): int
    {
        return count(array_filter(
            $this->candidatures->findBy(['dateEnvoi' => null]),
            static fn (Candidature $c): bool => $c->getStatut()->estEnvoyee(),
        ));
    }

    public function suiviVide(): bool
    {
        return 0 === $this->candidatures->count([]) && 0 === $this->evenements->count(['suivi' => true]);
    }

    private function envoi(Candidature $c): ?LigneDemarche
    {
        $date = $c->getStatut()->estEnvoyee() ? $c->getDateEnvoi() : null;

        return null === $date ? null : $this->ligneCandidature(RubriqueExport::Candidatures, $c, $date);
    }

    private function relance(Candidature $c): ?LigneDemarche
    {
        $date = $c->getStatut()->relancable() ? $c->getRelancePrevue() : null;

        return null === $date ? null : $this->ligneCandidature(RubriqueExport::Relances, $c, $date);
    }

    private function entretien(Candidature $c): ?LigneDemarche
    {
        $date = $c->getDateEntretien();

        return null === $date ? null : $this->ligneCandidature(RubriqueExport::Entretiens, $c, $date, true);
    }

    private function ligneCandidature(RubriqueExport $rubrique, Candidature $c, \DateTimeImmutable $date, bool $avecHeure = false): LigneDemarche
    {
        return new LigneDemarche(
            rubrique: $rubrique,
            date: $date,
            avecHeure: $avecHeure,
            entreprise: $c->getEntreprise(),
            intitule: $c->getIntitule(),
            statut: $c->getStatut()->value,
            lieu: $c->getLocalisation(),
            contact: $c->getContact(),
            source: $c->getSource(),
            lien: $c->getLien(),
            aVenir: $avecHeure && $date > $this->horloge->now(),
        );
    }

    private function evenement(Evenement $e): LigneDemarche
    {
        return new LigneDemarche(
            rubrique: RubriqueExport::Evenements,
            date: $e->getDate(),
            avecHeure: true,
            entreprise: null,
            intitule: $e->getTitre(),
            statut: $e->getType()->libelle(),
            lieu: $e->getLieu(),
            source: FranceTravailEvenements::SOURCE === $e->getSource() ? 'France Travail' : $e->getSource(),
            lien: $e->getUrl(),
            aVenir: $e->getDate() > $this->horloge->now(),
        );
    }
}
