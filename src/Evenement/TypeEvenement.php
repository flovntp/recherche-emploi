<?php

declare(strict_types=1);

namespace App\Evenement;

enum TypeEvenement: string
{
    case Salon = 'salon';
    case Forum = 'forum';
    case JobDating = 'job_dating';
    case Reunion = 'reunion';

    public function libelle(): string
    {
        return match ($this) {
            self::Salon => 'Salon',
            self::Forum => 'Forum',
            self::JobDating => 'Job dating',
            self::Reunion => 'Réunion',
        };
    }

    /** Déduit le type d'un libellé libre de la source ; « réunion » par défaut. */
    public static function depuisLibelle(string $libelle): self
    {
        $texte = mb_strtolower(str_replace(['-', '_'], ' ', $libelle));

        return match (true) {
            str_contains($texte, 'salon') => self::Salon,
            str_contains($texte, 'forum') => self::Forum,
            str_contains($texte, 'job dating'), str_contains($texte, 'jobdating'), str_contains($texte, 'recrutement') => self::JobDating,
            default => self::Reunion,
        };
    }
}
