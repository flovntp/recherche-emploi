<?php

declare(strict_types=1);

namespace App\Notification;

/** La phrase affichée après un essai, composée à partir du bilan de la diffusion. */
final class MessageEssai
{
    private const REFUS = 'par le service de notifications';

    /** @param ?bool $appareilAbonne false : l'appareil qui a demandé l'essai n'est plus abonné */
    public static function composer(ResultatEnvoi $bilan, ?bool $appareilAbonne): string
    {
        $phrases = [self::remise($bilan)];
        if ($bilan->supprimes > 0) {
            $phrases[] = sprintf(
                '%s : réactivez les notifications sur l\'appareil concerné.',
                1 === $bilan->supprimes ? '1 abonnement avait expiré' : $bilan->supprimes.' abonnements avaient expiré',
            );
        }
        if (false === $appareilAbonne) {
            $phrases[] = 'Cet appareil n\'est plus abonné : touchez « Activer les notifications sur cet appareil ».';
        }

        return implode(' ', $phrases);
    }

    private static function remise(ResultatEnvoi $bilan): string
    {
        $joints = $bilan->reussis;
        $echecs = $bilan->echecs;
        if (0 === $joints) {
            return 0 === $echecs ? 'L\'essai n\'a été remis à aucun appareil.' : sprintf(
                'L\'essai n\'a pas pu être remis : %s %s.',
                1 === $echecs ? 'l\'envoi vers 1 appareil a été refusé' : 'les envois vers '.$echecs.' appareils ont été refusés',
                self::REFUS,
            );
        }
        $phrase = sprintf('Notification d\'essai envoyée à %d %s.', $joints, 1 === $joints ? 'appareil' : 'appareils');
        if (0 === $echecs) {
            return $phrase;
        }

        return $phrase.sprintf(
            ' %s %s.',
            1 === $echecs ? 'L\'envoi vers 1 autre appareil a été refusé' : 'Les envois vers '.$echecs.' autres appareils ont été refusés',
            self::REFUS,
        );
    }
}
