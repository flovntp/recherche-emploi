<?php

declare(strict_types=1);

namespace App\Notification;

use App\Candidature\RapprochementSuivi;
use App\Offre\Concordance\EvaluateurConcordance;
use App\Offre\Offre;
use App\Recherche\FiltresRecherche;
use App\Recherche\NouvellesOffresTrouvees;
use App\Recherche\RechercheOffreRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Une seule notification groupée par recherche et par passage : « N nouvelles offres de <titre> », pour les offres
 * nouvelles qui passent les filtres (salaire, concordance). Les offres déjà au suivi, ou semblables à une candidature, sont
 * écartées : ni comptées, ni citées, ni marquées notifiées ; s'il n'en reste aucune, pas de notification.
 * Un échec n'interrompt jamais la veille : il est journalisé.
 */
final class NotifierNouvellesOffres
{
    public function __construct(
        private readonly FiltresRecherche $filtres,
        private readonly EvaluateurConcordance $concordance,
        private readonly RapprochementSuivi $rapprochement,
        private readonly EnvoiNotifications $envoi,
        private readonly RechercheOffreRepository $liens,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function __invoke(NouvellesOffresTrouvees $evenement): void
    {
        try {
            $this->notifier($evenement);
        } catch (\Throwable $e) {
            $this->logger->error('Notification des nouvelles offres impossible : {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }

    private function notifier(NouvellesOffresTrouvees $evenement): void
    {
        $recherche = $evenement->recherche;
        if (!$recherche->isNotifier()) {
            return;
        }
        $retenues = array_values(array_filter(
            $evenement->offres,
            fn (Offre $offre): bool => $this->filtres->passe($recherche, $offre, $this->concordance->score($recherche, $offre)),
        ));
        $retenues = $this->rapprochement->inconnues($retenues);
        if ([] === $retenues) {
            return;
        }
        $id = (int) $recherche->getId();
        // Le lien est construit ici à partir d'identifiants, jamais depuis une donnée d'offre.
        $message = MessagePush::nouvellesOffres($recherche->titre(), $id, $retenues, $this->adresse($id, $retenues));
        if ($this->envoi->diffuser($message)->reussis > 0) {
            $this->liens->marquerNotifiees($recherche, $retenues, $this->horloge->now());
        }
    }

    /**
     * Une seule offre s'ouvre directement ; plusieurs, dans la liste de leur recherche.
     *
     * @param non-empty-list<Offre> $offres
     */
    private function adresse(int $recherche, array $offres): string
    {
        return 1 === count($offres)
            ? $this->urls->generate('offre', ['id' => $offres[0]->getId(), 'recherche' => $recherche])
            : $this->urls->generate('offres', ['recherche' => $recherche]);
    }
}
