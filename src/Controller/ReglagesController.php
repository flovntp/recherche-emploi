<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Ia\RegistreFournisseurs;
use App\Notification\AbonnementPushRepository;
use App\Reglages\DelaiRelanceType;
use App\Reglages\MessageBloc;
use App\Reglages\Reglages;
use App\Reglages\ReglagesIaType;
use App\Reglages\StockReglages;
use App\Securite\JetonFormulaire;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReglagesController extends AbstractController
{
    use RetourJetonRefuse;

    /** Résultat du test, gardé en session le temps de la redirection : il s'affiche dans le bloc « IA utilisée », pas en haut de page. */
    private const CLE_RESULTAT_TEST = 'reglages_test_ia';

    public function __construct(
        private readonly RegistreFournisseurs $registre,
        private readonly StockReglages $stock,
        private readonly SuiviAssistant $assistant,
        private readonly CoffreSecrets $coffre,
        private readonly AbonnementPushRepository $abonnements,
        private readonly MessageBloc $messages,
    ) {
    }

    #[Route('/reglages', name: 'reglages', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $reglages = $this->stock->charger();
        $ia = $this->createForm(ReglagesIaType::class, $this->donneesIa($reglages), ['fournisseurs' => $this->registre->tous()]);
        $relance = $this->createForm(DelaiRelanceType::class, [
            'relanceJours' => $reglages->getRelanceJours(),
            'rappelRelances' => $reglages->isRappelRelances(),
        ]);

        $ia->handleRequest($request);
        $relance->handleRequest($request);
        if (JetonFormulaire::refuse($ia, $relance)) {
            return $this->retourApresRefus($request);
        }

        if ($ia->isSubmitted() && $ia->isValid()) {
            $this->enregistrerIa($reglages, $ia->getData());
            $request->getSession()->set(self::CLE_RESULTAT_TEST, $this->testerIa($reglages->getFournisseurActif()));

            return $this->redirectToRoute('reglages');
        }
        if ($relance->isSubmitted() && $relance->isValid()) {
            $this->enregistrerRelance($reglages, $relance->getData());
            $this->messages->annoncer($request, MessageBloc::RELANCE, 'succes', 'Réglages de relance enregistrés.');

            return $this->redirectToRoute('reglages');
        }

        return $this->afficher($request, $ia, $relance);
    }

    private function afficher(Request $request, FormInterface $ia, FormInterface $relance): Response
    {
        return $this->render('reglages/index.html.twig', [
            'formulaireIa' => $ia,
            'formulaireRelance' => $relance,
            'fournisseurs' => $this->registre->tous(),
            'resultatTest' => $request->getSession()->remove(self::CLE_RESULTAT_TEST),
            'configuration' => $this->assistant->lignes(),
            'aucunAppareil' => [] === $this->abonnements->tous(),
            'messageRelance' => $this->messages->prendre($request, MessageBloc::RELANCE),
        ], new Response(status: $ia->isSubmitted() || $relance->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** @param array{relanceJours: int, rappelRelances: bool} $donnees */
    private function enregistrerRelance(Reglages $reglages, array $donnees): void
    {
        $reglages->setRelanceJours((int) $donnees['relanceJours']);
        $reglages->setRappelRelances((bool) $donnees['rappelRelances']);
        $this->stock->enregistrer();
    }

    private function retourApresRefus(Request $request): RedirectResponse
    {
        // Le bloc « IA utilisée » est un cadre Turbo : le message flash, hors du cadre, n'y serait pas vu.
        if ('reglages-ia' === $request->headers->get('Turbo-Frame')) {
            $request->getSession()->set(self::CLE_RESULTAT_TEST, ['type' => 'erreur', 'message' => JetonFormulaire::MESSAGE]);
        }

        return $this->retourJetonRefuse($this->generateUrl('reglages'));
    }

    /**
     * Un échec ne touche pas à l'étape 1 du guidage : la passer « en erreur » renverrait toute l'appli vers l'assistant.
     *
     * @return array{type: string, message: string}
     */
    private function testerIa(?string $identifiant): array
    {
        $fournisseur = null === $identifiant ? null : $this->registre->trouver($identifiant);
        if (null === $fournisseur) {
            return ['type' => 'avertissement', 'message' => 'Aucune IA choisie : les fonctions qui s\'en servent sont arrêtées.'];
        }
        set_time_limit(0);
        $resultat = $fournisseur->testerConnexion();
        if ($resultat->reussi) {
            $this->assistant->marquer(EtapeAssistant::Fournisseur, StatutEtape::Faite);
        }

        return [
            'type' => $resultat->reussi ? 'succes' : 'erreur',
            'message' => $this->coffre->masquer($resultat->message),
        ];
    }

    /** @return array{fournisseur: ?string, parametres: array<string, array<string, mixed>>} */
    private function donneesIa(Reglages $reglages): array
    {
        $parametres = [];
        foreach (array_keys($this->registre->tous()) as $identifiant) {
            $parametres[$identifiant] = $reglages->getParametresIa()[$identifiant] ?? ['delai' => null];
        }

        return ['fournisseur' => $reglages->getFournisseurActif(), 'parametres' => $parametres];
    }

    /** @param array{fournisseur: ?string, parametres: array<string, array<string, mixed>>} $donnees */
    private function enregistrerIa(Reglages $reglages, array $donnees): void
    {
        $parametres = [];
        foreach ($donnees['parametres'] as $identifiant => $saisi) {
            $parametres[$identifiant] = array_filter([
                'delai' => isset($saisi['delai']) ? (int) $saisi['delai'] : null,
            ], static fn (?int $v): bool => null !== $v);
        }
        $reglages->setFournisseurActif($donnees['fournisseur']);
        $reglages->setParametresIa($parametres);
        $this->stock->enregistrer();
    }
}
