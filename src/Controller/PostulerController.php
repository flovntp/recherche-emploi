<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\ErreurBibliotheque;
use App\Bibliotheque\GenerationEnCours;
use App\Bibliotheque\MessagePostuler;
use App\Bibliotheque\Metier;
use App\Bibliotheque\MetierRepository;
use App\Bibliotheque\PanneauPostuler;
use App\Bibliotheque\PartieVariante;
use App\Bibliotheque\VarianteCv;
use App\Bibliotheque\VarianteRepository;
use App\Bibliotheque\VerrouGeneration;
use App\Candidature\AjouteurAuSuivi;
use App\Ia\ErreurFournisseur;
use App\Offre\Offre;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Postuler » : le cadre Turbo de la carte d'offre et la page /offres/{id}/postuler. Une action réussie redirige vers
 * la page ; une action refusée la rend directement, avec la saisie gardée.
 */
final class PostulerController extends AbstractController
{
    public function __construct(
        private readonly BibliothequeCv $bibliotheque,
        private readonly MetierRepository $metiers,
        private readonly VarianteRepository $variantes,
        private readonly AjouteurAuSuivi $suivi,
        private readonly PanneauPostuler $panneau,
        private readonly VerrouGeneration $verrou,
    ) {
    }

    #[Route('/offres/{id}/postuler', name: 'postuler', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(Request $request, Offre $offre): Response
    {
        $messages = $request->getSession()->getFlashBag()->get(MessagePostuler::TYPE_FLASH);

        return $this->page($request, $offre, $messages);
    }

    #[Route('/offres/{id}/postuler/metier', name: 'postuler_metier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function creerMetier(Request $request, Offre $offre): Response
    {
        $libelle = (string) $request->request->get('libelle');

        return $this->agir($request, $offre, fn (): array => $this->generation($request, $offre, fn (): array => $this->metierAvecCv($libelle)));
    }

    #[Route('/offres/{id}/postuler', name: 'postuler_generer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function generer(Request $request, Offre $offre): Response
    {
        return $this->agir($request, $offre, function () use ($request, $offre): array {
            $metier = $this->metierDemande($request);
            $partie = $this->partieDemandee($request);
            $succes = $this->generation($request, $offre, fn (): string => $this->produire($request, $offre, $metier, $partie));

            return [$metier, MessagePostuler::succes($succes)];
        });
    }

    #[Route('/offres/{id}/postuler/lettre', name: 'postuler_lettre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enregistrerLettre(Request $request, Offre $offre): Response
    {
        return $this->agir($request, $offre, function () use ($request, $offre): array {
            $metier = $this->metierDemande($request);
            $this->bibliotheque->enregistrerLettre($this->variante($metier, $offre), (string) $request->request->get('lettre'));

            return [$metier, MessagePostuler::succes('Lettre enregistrée, PDF régénéré.')];
        });
    }

    /** R14 : créée à « À envoyer » une fois la variante générée ; une offre déjà suivie n'est pas ajoutée deux fois. */
    #[Route('/offres/{id}/postuler/suivi', name: 'postuler_suivi', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ajouterAuSuivi(Request $request, Offre $offre): Response
    {
        return $this->agir($request, $offre, function () use ($request, $offre): array {
            $metier = $this->metierDemande($request);
            $variante = $this->variante($metier, $offre);
            [$candidature, $creee] = $this->suivi->ajouter($offre, $variante);
            $message = $this->suivi->message($candidature, $variante, $creee);

            return [$metier, $creee ? MessagePostuler::succes($message) : MessagePostuler::info($message)];
        });
    }

    /** @param list<MessagePostuler> $messages */
    private function page(Request $request, Offre $offre, array $messages, int $statut = Response::HTTP_OK): Response
    {
        return $this->render('postuler/index.html.twig', $this->panneau->variables($request, $offre, $messages), new Response(status: $statut));
    }

    /**
     * Jeton, erreurs et retour communs aux envois.
     *
     * @param callable(): array{0: Metier, 1: MessagePostuler} $action
     */
    private function agir(Request $request, Offre $offre, callable $action): Response
    {
        if (!$this->isCsrfTokenValid('postuler-'.$offre->getId(), (string) $request->request->get('_token'))) {
            return $this->page($request, $offre, [MessagePostuler::erreur('Jeton de sécurité invalide, réessayez.')], Response::HTTP_FORBIDDEN);
        }
        try {
            [$metier, $message] = $action();
        } catch (GenerationEnCours|ErreurBibliotheque|ErreurFournisseur $e) {
            $statut = match (true) {
                $e instanceof GenerationEnCours => Response::HTTP_CONFLICT,
                $e instanceof ErreurFournisseur => Response::HTTP_BAD_GATEWAY,
                default => Response::HTTP_UNPROCESSABLE_ENTITY,
            };

            return $this->page($request, $offre, [MessagePostuler::erreur($e->getMessage())], $statut);
        }
        $this->addFlash(MessagePostuler::TYPE_FLASH, $message);

        return $this->redirectToRoute('postuler', ['id' => $offre->getId(), 'metier' => $metier->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Un appel à l'IA : un seul à la fois pour l'offre, session libérée pour que les autres pages restent utilisables.
     *
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    private function generation(Request $request, Offre $offre, callable $action): mixed
    {
        return $this->verrou->pendant((int) $offre->getId(), function () use ($request, $action): mixed {
            $request->getSession()->save();
            set_time_limit(0);

            return $action();
        });
    }

    /**
     * Génère le CV adapté et la lettre, ou refait la seule partie demandée.
     *
     * @return string le message de succès
     */
    private function produire(Request $request, Offre $offre, Metier $metier, ?PartieVariante $partie): string
    {
        $instructions = (string) $request->request->get('instructions');
        $confirme = '1' === $request->request->get('confirme');
        if (null === $partie) {
            $this->bibliotheque->postuler($metier, $offre, $instructions, $confirme);

            return 'CV adapté et lettre générés.';
        }
        $this->bibliotheque->refaire($this->variante($metier, $offre), $partie, $instructions, $confirme);

        return match ($partie) {
            PartieVariante::Cv => 'CV adapté refait, la lettre est inchangée.',
            PartieVariante::Lettre => 'Lettre refaite, le CV adapté est inchangé.',
        };
    }

    /** @throws ErreurBibliotheque */
    private function partieDemandee(Request $request): ?PartieVariante
    {
        if (!$request->request->has('partie')) {
            return null;
        }

        return PartieVariante::tryFrom((string) $request->request->get('partie'))
            ?? throw new ErreurBibliotheque('Partie à refaire inconnue : rechargez la page, puis réessayez.');
    }

    /** @return array{0: Metier, 1: MessagePostuler} le métier demandé, créé ou complété ; rien n'est écrasé */
    private function metierAvecCv(string $libelle): array
    {
        $metier = $this->bibliotheque->metierDeLibelle($libelle);
        if (null === $metier) {
            $metier = $this->bibliotheque->creerMetier($libelle);

            return [$metier, MessagePostuler::succes(sprintf('Métier « %s » créé, avec son CV de base.', $metier->getLibelle()))];
        }
        if ($metier->aUnCvDeBase()) {
            return [$metier, MessagePostuler::info(sprintf('Le métier « %s » existe déjà : il est sélectionné, son CV de base est inchangé.', $metier->getLibelle()))];
        }
        $this->bibliotheque->genererBase($metier, false);

        return [$metier, MessagePostuler::succes(sprintf('CV de base généré pour « %s ».', $metier->getLibelle()))];
    }

    /** @throws ErreurBibliotheque */
    private function metierDemande(Request $request): Metier
    {
        return $this->metiers->find($request->request->getInt('metier'))
            ?? throw new ErreurBibliotheque('Choisissez un métier, puis réessayez.');
    }

    /** @throws ErreurBibliotheque */
    private function variante(Metier $metier, Offre $offre): VarianteCv
    {
        return $this->variantes->trouver($metier, $offre)
            ?? throw new ErreurBibliotheque('Générez d\'abord le CV adapté et la lettre.');
    }
}
