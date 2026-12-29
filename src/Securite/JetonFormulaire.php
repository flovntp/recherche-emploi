<?php

declare(strict_types=1);

namespace App\Securite;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Jeton CSRF refusé sur un formulaire Symfony : la saisie reçue peut être celle d'un attaquant. La page ne doit ni la
 * réafficher ni l'enregistrer (certains formulaires écrivent directement dans l'entité : aucun flush ensuite).
 */
final class JetonFormulaire
{
    public const MESSAGE = 'Jeton de sécurité invalide : rien n\'a été enregistré, réessayez.';

    /** Vrai si l'un des formulaires envoyés porte à sa racine l'erreur du jeton (CsrfValidationListener). */
    public static function refuse(FormInterface ...$formulaires): bool
    {
        foreach ($formulaires as $formulaire) {
            if (!$formulaire->isSubmitted()) {
                continue;
            }
            foreach ($formulaire->getErrors() as $erreur) {
                if ($erreur->getCause() instanceof CsrfToken) {
                    return true;
                }
            }
        }

        return false;
    }
}
