<?php

declare(strict_types=1);

namespace App\Notification;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Envoie un message à tous les abonnements : note les succès, supprime les abonnements expirés (404/410), journalise le reste. */
class EnvoiNotifications
{
    public function __construct(
        private readonly AbonnementPushRepository $abonnements,
        private readonly PasserelleWebPush $passerelle,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @throws ErreurPush les notifications ne peuvent pas partir (clés absentes) */
    public function diffuser(MessagePush $message): ResultatEnvoi
    {
        $abonnements = $this->abonnements->tous();
        if ([] === $abonnements) {
            return new ResultatEnvoi();
        }
        $parEndpoint = [];
        foreach ($abonnements as $abonnement) {
            $parEndpoint[$abonnement->getEndpoint()] = $abonnement;
        }
        $bilan = [0, 0, 0];
        foreach ($this->passerelle->envoyer($abonnements, $message) as $rapport) {
            $this->traiter($rapport, $parEndpoint[$rapport->endpoint] ?? null, $bilan);
        }
        $this->em->flush();

        return new ResultatEnvoi(...$bilan);
    }

    /**
     * @param array{0: int, 1: int, 2: int} $bilan réussis, supprimés, échecs
     */
    private function traiter(RapportPush $rapport, ?AbonnementPush $abonnement, array &$bilan): void
    {
        if ($rapport->reussi) {
            $abonnement?->noterSucces($this->horloge->now());
            ++$bilan[0];
        } elseif ($rapport->expire && null !== $abonnement) {
            $this->em->remove($abonnement);
            ++$bilan[1];
        } else {
            // En « error » : sans Monolog, le journal de Symfony n'écrit rien en dessous en production.
            $this->logger->error('Notification push non remise ({raison}).', ['raison' => $rapport->raison]);
            ++$bilan[2];
        }
    }
}
