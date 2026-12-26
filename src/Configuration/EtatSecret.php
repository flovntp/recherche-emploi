<?php

declare(strict_types=1);

namespace App\Configuration;

/** Ce que l'interface montre d'un secret : jamais sa valeur, seulement son état (R22, R32). */
enum EtatSecret: string
{
    case Configuree = 'configuree';
    case Absente = 'absente';
    case EnErreur = 'erreur';

    public function libelle(): string
    {
        return match ($this) {
            self::Configuree => 'Configurée',
            self::Absente => 'Absente',
            self::EnErreur => 'En erreur',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Configuree => 'vert',
            self::Absente => 'jaune',
            self::EnErreur => 'rouge',
        };
    }
}
