<?php

namespace App;

use App\Donnees\ConfigurationInstance;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Fuseau de l'instance quand APP_TIMEZONE n'est pas fourni. */
    public const FUSEAU_PAR_DEFAUT = 'Europe/Paris';

    /**
     * Les dates sont stockées sans fuseau (SQLite DATETIME) : l'application entière
     * travaille dans le fuseau de l'instance, pour que l'heure affichée, celle de la
     * planification et celle des API restent cohérentes, quel que soit le php.ini du serveur.
     */
    public function boot(): void
    {
        $fuseau = $_SERVER['APP_TIMEZONE'] ?? $_ENV['APP_TIMEZONE'] ?? '';
        date_default_timezone_set(\is_string($fuseau) && '' !== $fuseau && \in_array($fuseau, \DateTimeZone::listIdentifiers(), true) ? $fuseau : self::FUSEAU_PAR_DEFAUT);

        ConfigurationInstance::chargerDepuisEnvironnement();

        parent::boot();
    }
}
