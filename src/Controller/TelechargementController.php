<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\Metier;
use App\Bibliotheque\StockagePdf;
use App\Bibliotheque\VarianteCv;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Téléchargement des PDF : l'identifiant vient de la base, le chemin n'est jamais lu dans la requête. */
final class TelechargementController extends AbstractController
{
    public function __construct(private readonly StockagePdf $stockage)
    {
    }

    #[Route('/bibliotheque/metier/{id}/cv.pdf', name: 'telecharger_cv_base', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cvBase(Metier $metier): Response
    {
        return $this->pdf($metier->getCvFichier());
    }

    #[Route('/bibliotheque/variante/{id}/cv.pdf', name: 'telecharger_cv_variante', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cvVariante(VarianteCv $variante): Response
    {
        return $this->pdf($variante->getCvFichier());
    }

    #[Route('/bibliotheque/variante/{id}/lettre.pdf', name: 'telecharger_lettre', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function lettre(VarianteCv $variante): Response
    {
        return $this->pdf($variante->getLettreFichier());
    }

    private function pdf(?string $cheminRelatif): Response
    {
        $contenu = null === $cheminRelatif || '' === $cheminRelatif ? null : $this->stockage->lire($cheminRelatif);
        if (null === $contenu) {
            throw $this->createNotFoundException('Ce fichier n\'existe pas ou n\'a pas encore été généré.');
        }
        $reponse = new Response($contenu, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $reponse->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, basename($cheminRelatif)));

        return $reponse;
    }
}
