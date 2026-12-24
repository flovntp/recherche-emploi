<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Reglages\Reglages;
use App\Reglages\ReglagesType;
use App\Reglages\StockReglages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReglagesController extends AbstractController
{
    public function __construct(
        private readonly RegistreFournisseurs $registre,
        private readonly StockReglages $stock,
    ) {
    }

    #[Route('/reglages', name: 'reglages', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $reglages = $this->stock->charger();
        $formulaire = $this->createForm(ReglagesType::class, $this->donnees($reglages), ['fournisseurs' => $this->registre->tous()]);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->enregistrer($reglages, $formulaire->getData());
            $this->addFlash('succes', 'Réglages enregistrés.');

            return $this->redirectToRoute('reglages');
        }

        return $this->render('reglages/index.html.twig', [
            'formulaire' => $formulaire,
            'fournisseurs' => $this->registre->tous(),
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/reglages/tester/{identifiant}', name: 'reglages_tester', methods: ['POST'])]
    public function tester(string $identifiant, Request $request): RedirectResponse
    {
        $fournisseur = $this->registre->trouver($identifiant) ?? throw $this->createNotFoundException();
        if ($this->isCsrfTokenValid('tester-'.$identifiant, (string) $request->request->get('_token'))) {
            $this->signaler($fournisseur);
        } else {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        }

        return $this->redirectToRoute('reglages');
    }

    private function signaler(FournisseurIa $fournisseur): void
    {
        set_time_limit(0);
        $resultat = $fournisseur->testerConnexion();
        $this->addFlash($resultat->reussi ? 'succes' : 'erreur', sprintf('%s : %s', $fournisseur->nom(), $resultat->message));
    }

    /** @return array{fournisseur: ?string, parametres: array<string, array<string, mixed>>} */
    private function donnees(Reglages $reglages): array
    {
        $parametres = [];
        foreach (array_keys($this->registre->tous()) as $identifiant) {
            $parametres[$identifiant] = $reglages->getParametresIa()[$identifiant] ?? ['binaire' => '', 'delai' => null];
        }

        return ['fournisseur' => $reglages->getFournisseurActif(), 'parametres' => $parametres];
    }

    /** @param array{fournisseur: ?string, parametres: array<string, array<string, mixed>>} $donnees */
    private function enregistrer(Reglages $reglages, array $donnees): void
    {
        $parametres = [];
        foreach ($donnees['parametres'] as $identifiant => $saisi) {
            $parametres[$identifiant] = array_filter([
                'binaire' => trim((string) ($saisi['binaire'] ?? '')),
                'delai' => isset($saisi['delai']) ? (int) $saisi['delai'] : null,
            ], static fn (mixed $v): bool => null !== $v && '' !== $v);
        }
        $reglages->setFournisseurActif($donnees['fournisseur']);
        $reglages->setParametresIa($parametres);
        $this->stock->enregistrer();
    }
}
