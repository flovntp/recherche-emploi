<?php

declare(strict_types=1);

namespace App\Controller;

use App\Securite\JetonFormulaire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Pour les contrôleurs, après JetonFormulaire::refuse() : la page est redemandée, vide de la saisie reçue. */
trait RetourJetonRefuse
{
    private function retourJetonRefuse(string $adresse): RedirectResponse
    {
        $this->addFlash('erreur', JetonFormulaire::MESSAGE);

        return $this->redirect($adresse, Response::HTTP_SEE_OTHER);
    }
}
