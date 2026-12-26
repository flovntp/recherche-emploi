<?php

declare(strict_types=1);

namespace App\Assistant;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * État de l'assistant de première connexion, gardé côté serveur : un statut par étape, l'étape courante
 * (la première des étapes 1 à 4 ni faite ni passée) et « configuration complète ».
 * Sans statut enregistré, une étape est « faite » si l'instance l'est déjà (voir ConstatConfiguration).
 */
class SuiviAssistant
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConstatConfiguration $constat,
        private readonly ClockInterface $horloge,
    ) {
    }

    public function statut(EtapeAssistant $etape): StatutEtape
    {
        if (!$etape->disponible()) {
            return StatutEtape::Bientot;
        }
        $enregistree = $this->enregistree($etape);
        if (null !== $enregistree) {
            return $enregistree->getStatut();
        }

        return $this->constat->fait($etape) ? StatutEtape::Faite : StatutEtape::AFaire;
    }

    public function detail(EtapeAssistant $etape): ?string
    {
        return $this->enregistree($etape)?->getDetail();
    }

    /** @return array<string, string> erreurs par élément de l'étape (ex. source d'offres → message) */
    public function erreurs(EtapeAssistant $etape): array
    {
        return $this->enregistree($etape)?->getErreurs() ?? [];
    }

    /**
     * @param array<string, string> $erreurs messages par élément de l'étape (remplacent les précédents)
     *
     * @throws ErreurAssistant étape « bientôt disponible » : elle ne se valide pas
     */
    public function marquer(EtapeAssistant $etape, StatutEtape $statut, ?string $detail = null, array $erreurs = []): void
    {
        if (!$etape->disponible() || StatutEtape::Bientot === $statut) {
            throw new ErreurAssistant('Cette étape sera disponible dans une prochaine mise à jour.');
        }
        $enregistree = $this->enregistree($etape);
        if (null === $enregistree) {
            $this->em->persist(new EtapeEnregistree($etape, $statut, $detail, $this->horloge->now(), $erreurs));
        } else {
            $enregistree->remplacer($statut, $detail, $this->horloge->now(), $erreurs);
        }
        $this->em->flush();
    }

    /** L'étape à ouvrir pour reprendre là où on s'est arrêté ; null quand la configuration est complète. */
    public function courante(): ?EtapeAssistant
    {
        foreach (EtapeAssistant::requises() as $etape) {
            if (!$this->statut($etape)->termine()) {
                return $etape;
            }
        }

        return null;
    }

    /** Étapes 1 à 4 faites ou passées ; les étapes « bientôt » ne comptent pas. */
    public function complete(): bool
    {
        return null === $this->courante();
    }

    /** @return list<LigneConfiguration> les six étapes, dans l'ordre */
    public function lignes(): array
    {
        return array_map(
            fn (EtapeAssistant $etape): LigneConfiguration => new LigneConfiguration($etape, $this->statut($etape), $this->detail($etape)),
            EtapeAssistant::cases(),
        );
    }

    /** @return list<EtapeAssistant> les étapes passées ou en erreur, à reprendre */
    public function aReprendre(): array
    {
        return array_values(array_filter(
            EtapeAssistant::requises(),
            fn (EtapeAssistant $etape): bool => in_array($this->statut($etape), [StatutEtape::Passee, StatutEtape::Erreur], true),
        ));
    }

    private function enregistree(EtapeAssistant $etape): ?EtapeEnregistree
    {
        return $this->em->find(EtapeEnregistree::class, $etape->value);
    }
}
