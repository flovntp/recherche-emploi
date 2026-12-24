<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\CritereRecherche;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Une source d'offres. Ajouter une source (ex. un site d'offres en télétravail) = une seule classe
 * qui implémente cette interface : le tag est posé automatiquement.
 */
#[AutoconfigureTag(SourceOffres::TAG)]
interface SourceOffres
{
    public const TAG = 'app.source_offres';

    /** Identifiant stable, stocké en base (ex. « adzuna »). */
    public function identifiant(): string;

    /** Nom lisible (ex. « Adzuna »). */
    public function nom(): string;

    /** Les identifiants nécessaires sont-ils fournis ? Sinon la source est ignorée. */
    public function estConfiguree(): bool;

    /** Cette source sait-elle traiter ce critère ? (ex. Remotive ne sert que le full remote.) */
    public function accepte(CritereRecherche $critere): bool;

    /** @throws ErreurSource la source est injoignable ou répond une erreur */
    public function rechercher(CritereRecherche $critere): ResultatSource;

    /**
     * Les offres seules (voir le trait ChercheLesOffres).
     *
     * @return list<OffreBrute>
     *
     * @throws ErreurSource
     */
    public function chercher(CritereRecherche $critere): array;
}
