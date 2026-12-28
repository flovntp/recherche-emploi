<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\ErreurSecret;
use App\Notification\AbonnementPush;
use App\Notification\AbonnementPushRepository;
use App\Notification\ClesVapid;
use App\Notification\CreationCles;
use App\Notification\EndpointPush;
use App\Notification\EnvoiNotifications;
use App\Notification\ErreurPush;
use App\Notification\MessageEssai;
use App\Notification\MessagePush;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Notifications push : clé publique, création des clés, abonnement et désabonnement d'un appareil, essai. JSON partout.
 * GET /notifications/cle donne aussi le jeton CSRF à renvoyer dans l'en-tête X-CSRF-Token des appels d'écriture
 * (un autre site ne peut pas lire cette réponse : même origine seulement).
 */
final class NotificationController extends AbstractController
{
    public const JETON = 'notifications';
    public const EN_TETE_JETON = 'X-CSRF-Token';
    private const FORMAT_CLE = '/^[A-Za-z0-9_\-+\/=]+$/';
    private const LONGUEUR_P256DH_MAX = 255;
    private const LONGUEUR_AUTH_MAX = 100;
    private const CLE_CHIFFREMENT_ABSENTE = 'Les notifications ne peuvent pas être activées : la clé de chiffrement de l\'application n\'est pas en place. Elle se crée à l\'installation (documentation, « Chiffrement des secrets »).';
    private const CLES_INCOMPLETES = 'Les clés des notifications enregistrées sont incomplètes ou illisibles. Elles sont conservées : la documentation « Notifications » explique comment les remplacer.';

    public function __construct(
        private readonly AbonnementPushRepository $abonnements,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly ClesVapid $cles,
        private readonly EnvoiNotifications $envoi,
        private readonly CsrfTokenManagerInterface $jetons,
        private readonly CreationCles $creation,
        private readonly SuiviAssistant $assistant,
    ) {
    }

    #[Route('/notifications/cle', name: 'notifications_cle', methods: ['GET'])]
    public function cle(): JsonResponse
    {
        return new JsonResponse(['clePublique' => $this->clePublique(), 'jeton' => $this->jetons->getToken(self::JETON)->getValue()]);
    }

    /** Crée les clés au premier abonnement ; sans effet (200) si elles existent : jamais de remplacement depuis le web. */
    #[Route('/notifications/cles', name: 'notifications_creer_cles', methods: ['POST'])]
    public function creerCles(Request $request): JsonResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->erreur('Jeton de sécurité invalide.', Response::HTTP_FORBIDDEN);
        }
        try {
            $creees = $this->creation->creerSiAbsentes();
        } catch (ErreurSecret) {
            return $this->erreur(self::CLE_CHIFFREMENT_ABSENTE, Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $publique = $this->clePublique();
        if (null === $publique) {
            return $this->erreur(self::CLES_INCOMPLETES, Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['clePublique' => $publique], $creees ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    #[Route('/notifications/abonnements', name: 'notifications_abonner', methods: ['POST'])]
    public function abonner(Request $request): JsonResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->erreur('Jeton de sécurité invalide.', Response::HTTP_FORBIDDEN);
        }
        $donnees = $this->donnees($request);
        $endpoint = $this->texte($donnees['endpoint'] ?? null);
        $p256dh = $this->cleDeChiffrement($donnees['keys']['p256dh'] ?? null, self::LONGUEUR_P256DH_MAX);
        $auth = $this->cleDeChiffrement($donnees['keys']['auth'] ?? null, self::LONGUEUR_AUTH_MAX);
        if (null === $endpoint || !EndpointPush::estAutorise($endpoint) || null === $p256dh || null === $auth) {
            return $this->erreur('Abonnement refusé : service push inconnu ou clés manquantes.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $existant = $this->abonnements->trouverParEndpoint($endpoint);
        $existant?->changerCles($p256dh, $auth);
        if (null === $existant) {
            $this->em->persist(new AbonnementPush($endpoint, $p256dh, $auth, $this->horloge->now()));
        }
        $this->em->flush();
        $this->assistant->marquer(EtapeAssistant::Installation, StatutEtape::Faite);

        return new JsonResponse(['ok' => true], null === $existant ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    #[Route('/notifications/abonnements', name: 'notifications_desabonner', methods: ['DELETE'])]
    public function desabonner(Request $request): JsonResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->erreur('Jeton de sécurité invalide.', Response::HTTP_FORBIDDEN);
        }
        $endpoint = $this->texte($this->donnees($request)['endpoint'] ?? null);
        $abonnement = null === $endpoint ? null : $this->abonnements->trouverParEndpoint($endpoint);
        if (null !== $abonnement) {
            $this->em->remove($abonnement);
            $this->em->flush();
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/notifications/essai', name: 'notifications_essai', methods: ['POST'])]
    public function essai(Request $request): JsonResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->erreur('Jeton de sécurité invalide.', Response::HTTP_FORBIDDEN);
        }
        if ([] === $this->abonnements->tous()) {
            return $this->erreur('Aucun appareil n\'est abonné aux notifications.', Response::HTTP_CONFLICT);
        }
        try {
            $bilan = $this->envoi->diffuser(new MessagePush('Notification d\'essai', 'Les notifications fonctionnent sur cet appareil.', $this->generateUrl('offres'), 'essai'));
        } catch (ErreurPush $e) {
            return $this->erreur($e->getMessage(), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $appareilAbonne = $this->estAbonne($this->texte($this->donnees($request)['endpoint'] ?? null));

        return new JsonResponse([
            'envoyees' => $bilan->reussis,
            'supprimees' => $bilan->supprimes,
            'echecs' => $bilan->echecs,
            'message' => MessageEssai::composer($bilan, $appareilAbonne),
            'appareilAbonne' => $appareilAbonne,
        ]);
    }

    /** L'endpoint est-il encore abonné ? null s'il n'a pas été donné. */
    private function estAbonne(?string $endpoint): ?bool
    {
        return null === $endpoint ? null : null !== $this->abonnements->trouverParEndpoint($endpoint);
    }

    /** La clé publique, seulement si la paire est complète et lisible. */
    private function clePublique(): ?string
    {
        return $this->cles->sontConfigurees() ? $this->cles->publique() : null;
    }

    private function jetonValide(Request $request): bool
    {
        return $this->isCsrfTokenValid(self::JETON, (string) $request->headers->get(self::EN_TETE_JETON));
    }

    /** @return array<mixed> */
    private function donnees(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
    }

    /** Un texte non vide d'au plus AbonnementPush::ENDPOINT_LONGUEUR_MAX caractères, ou null. */
    private function texte(mixed $valeur): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';

        return '' === $texte || strlen($texte) > AbonnementPush::ENDPOINT_LONGUEUR_MAX ? null : $texte;
    }

    /** Une clé de chiffrement du navigateur : base64 (URL), non vide, d'au plus $max caractères, ou null. */
    private function cleDeChiffrement(mixed $valeur, int $max): ?string
    {
        $texte = $this->texte($valeur);

        return null === $texte || strlen($texte) > $max || 1 !== preg_match(self::FORMAT_CLE, $texte) ? null : $texte;
    }

    private function erreur(string $message, int $statut): JsonResponse
    {
        return new JsonResponse(['erreur' => $message], $statut);
    }
}
