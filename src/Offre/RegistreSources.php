<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\CritereRecherche;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Toutes les sources d'offres taguées, configurées ou non. */
class RegistreSources
{
    /** @var array<string, SourceOffres> */
    private array $parIdentifiant = [];

    /** @param iterable<SourceOffres> $sources */
    public function __construct(#[AutowireIterator(SourceOffres::TAG)] iterable $sources)
    {
        foreach ($sources as $source) {
            $this->parIdentifiant[$source->identifiant()] = $source;
        }
    }

    /** @return array<string, SourceOffres> */
    public function toutes(): array
    {
        return $this->parIdentifiant;
    }

    /** @return array<string, SourceOffres> uniquement celles dont les identifiants sont fournis */
    public function configurees(): array
    {
        return array_filter($this->parIdentifiant, static fn (SourceOffres $s): bool => $s->estConfiguree());
    }

    /**
     * @param list<CritereRecherche> $criteres
     *
     * @return array<string, SourceOffres> les sources configurées qui savent traiter au moins un des critères
     */
    public function configureesPour(array $criteres): array
    {
        return array_filter($this->configurees(), static function (SourceOffres $source) use ($criteres): bool {
            foreach ($criteres as $critere) {
                if ($source->accepte($critere)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** Y a-t-il une source configurée capable de chercher par ville + rayon (Adzuna, France Travail) ? */
    public function aUneSourceEnZone(): bool
    {
        return [] !== $this->configureesPour([new CritereRecherche('', false, 'ville', 0)]);
    }

    /** @return array<string, string> identifiant => nom lisible, pour les filtres */
    public function noms(): array
    {
        return array_map(static fn (SourceOffres $s): string => $s->nom(), $this->parIdentifiant);
    }
}
