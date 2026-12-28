<?php

declare(strict_types=1);

namespace App\Notification;

use App\Candidature\CandidatureRepository;
use App\Reglages\StockReglages;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Rappel du matin : une notification groupée par jour, à partir de 9 h (heure de Paris), pour les relances arrivées à
 * échéance depuis le dernier rappel. Sans envoi réussi, le rappel est retenté au réveil suivant, jusqu'à 20 h.
 */
#[AsMessageHandler]
final class RappelerRelancesHandler
{
    private const FUSEAU = 'Europe/Paris';
    /** Première heure d'envoi (9 h incluse) et première heure sans envoi (20 h). */
    private const DEBUT = 9;
    private const FIN = 20;

    public function __construct(
        private readonly StockReglages $reglages,
        private readonly CandidatureRepository $candidatures,
        private readonly EnvoiNotifications $envoi,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Une erreur est journalisée et n'arrête jamais le planificateur. */
    public function __invoke(RappelerRelances $message): void
    {
        try {
            $this->rappeler($this->horloge->now()->setTimezone(new \DateTimeZone(self::FUSEAU)));
        } catch (\Throwable $e) {
            $this->logger->error('Rappel des relances impossible : {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }

    private function rappeler(\DateTimeImmutable $maintenant): void
    {
        $heure = (int) $maintenant->format('G');
        $reglages = $this->reglages->charger();
        if ($heure < self::DEBUT || $heure >= self::FIN || !$reglages->isRappelRelances()) {
            return;
        }
        // La date du jour à Paris, sans heure ni fuseau : les colonnes sont de simples dates.
        $jour = new \DateTimeImmutable($maintenant->format('Y-m-d'));
        $dernier = $reglages->getDernierRappelRelances();
        if (null !== $dernier && $dernier->format('Y-m-d') >= $jour->format('Y-m-d')) {
            return;
        }
        $aRelancer = $this->candidatures->relancesEchues($dernier ?? $jour->modify('-1 day'), $jour);
        if ([] !== $aRelancer && 0 === $this->envoi->diffuser(MessagePush::relances($aRelancer, $this->urls->generate('suivi')))->reussis) {
            return;
        }
        $reglages->setDernierRappelRelances($jour);
        $this->reglages->enregistrer();
    }
}
