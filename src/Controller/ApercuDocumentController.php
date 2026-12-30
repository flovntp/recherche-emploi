<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\ContenuCv;
use App\Bibliotheque\LibellesCv;
use App\Bibliotheque\Metier;
use App\Bibliotheque\StockagePdf;
use App\Bibliotheque\VarianteCv;
use App\Profil\StockProfil;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Relecture d'un CV ou d'une lettre dans l'appli, avec retour ; le PDF reste servi par TelechargementController. */
final class ApercuDocumentController extends AbstractController
{
    private const TYPE_CV = 'cv';
    private const TYPE_LETTRE = 'lettre';

    public function __construct(
        private readonly StockagePdf $stockage,
        private readonly StockProfil $profils,
    ) {
    }

    #[Route('/bibliotheque/metier/{id}/cv', name: 'apercu_cv_base', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cvBase(Metier $metier): Response
    {
        if (!$metier->aUnCvDeBase()) {
            throw $this->createNotFoundException('Ce métier n\'a pas encore de CV de base.');
        }

        return $this->apercu(self::TYPE_CV, 'CV de base', (string) $metier->getCvFichier(), [
            'contenu' => $metier->getContenu(),
            'libelles' => LibellesCv::pour(null),
            'telechargement' => $this->generateUrl('telecharger_cv_base', ['id' => $metier->getId()]),
            'retour' => ['chemin' => $this->generateUrl('bibliotheque'), 'nom' => 'CV'],
        ]);
    }

    #[Route('/bibliotheque/variante/{id}/cv', name: 'apercu_cv_variante', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cvVariante(VarianteCv $variante): Response
    {
        return $this->apercuVariante($variante, self::TYPE_CV, 'CV adapté', $variante->getCvFichier(), [
            'contenu' => $variante->getContenu(),
            'telechargement' => $this->generateUrl('telecharger_cv_variante', ['id' => $variante->getId()]),
        ]);
    }

    #[Route('/bibliotheque/variante/{id}/lettre', name: 'apercu_lettre', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function lettre(VarianteCv $variante): Response
    {
        return $this->apercuVariante($variante, self::TYPE_LETTRE, 'Lettre de motivation', $variante->getLettreFichier(), [
            'lettre' => $variante->getLettre(),
            'telechargement' => $this->generateUrl('telecharger_lettre', ['id' => $variante->getId()]),
        ]);
    }

    /**
     * Ce que le CV adapté et la lettre ont en commun : l'offre, les libellés de sa langue et le retour vers « Postuler ».
     *
     * @param array<string, mixed> $variables
     */
    private function apercuVariante(VarianteCv $variante, string $type, string $titre, string $fichier, array $variables): Response
    {
        $retour = $this->generateUrl('postuler', ['id' => $variante->getOffre()->getId(), 'metier' => $variante->getMetier()->getId()]);

        return $this->apercu($type, $titre, $fichier, $variables + [
            'libelles' => $variante->getLibelles(),
            'offre' => $variante->getOffre(),
            'retour' => ['chemin' => $retour, 'nom' => 'Postuler'],
        ]);
    }

    /** @param array<string, mixed> $variables propres au document ; « contenu », « lettre » et « offre » valent null sinon */
    private function apercu(string $type, string $titre, string $fichier, array $variables): Response
    {
        return $this->render('bibliotheque/apercu.html.twig', $variables + [
            'type' => $type,
            'titre' => $titre,
            'profil' => $this->profils->lire(),
            'contenu' => null,
            'lettre' => null,
            'offre' => null,
            // La date écrite dans la lettre PDF n'est pas en base : c'est celle de l'écriture du fichier.
            'date' => $this->stockage->dateEcriture($fichier),
            'nom' => basename($fichier),
        ]);
    }
}
