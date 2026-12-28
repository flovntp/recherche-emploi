<?php

declare(strict_types=1);

namespace App\Notification;

/** Les notifications ne peuvent pas partir (clés VAPID absentes ou invalides) ; le message dit quoi faire. */
final class ErreurPush extends \RuntimeException
{
}
