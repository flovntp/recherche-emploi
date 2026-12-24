<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Twig\Components\BadgeStatut;

/** Étape d'une candidature ; la valeur est le libellé affiché et enregistré. */
enum StatutCandidature: string
{
    case AEnvoyer = 'À envoyer';
    case Envoyee = 'Envoyée';
    case Contactee = 'Contactée';
    case EntretienTechnique = 'Entretien technique';
    case EntretienRh = 'Entretien RH';
    case OffreRecue = 'Offre reçue';
    case Refusee = 'Refusée';
    case SansReponse = 'Sans réponse';

    /** @return list<string> libellés, dans l'ordre du parcours */
    public static function libelles(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }

    /** « Envoyée » au sens des statistiques : tout statut sauf « À envoyer ». */
    public function estEnvoyee(): bool
    {
        return self::AEnvoyer !== $this;
    }

    public function estEntretien(): bool
    {
        return self::EntretienTechnique === $this || self::EntretienRh === $this;
    }

    /** Active : tout sauf Refusée, Sans réponse et À envoyer. */
    public function estActive(): bool
    {
        return !in_array($this, [self::Refusee, self::SansReponse, self::AEnvoyer], true);
    }

    /** L'entreprise a répondu : Contactée, entretien, Offre reçue ou Refusée. */
    public function aUneReponse(): bool
    {
        return in_array($this, [self::Contactee, self::EntretienTechnique, self::EntretienRh, self::OffreRecue, self::Refusee], true);
    }

    /** Entretien atteint par le statut seul (une offre reçue suit un entretien). */
    public function aAtteintUnEntretien(): bool
    {
        return $this->estEntretien() || self::OffreRecue === $this;
    }

    /** Pas de relance pour Refusée, Offre reçue ni À envoyer. */
    public function relancable(): bool
    {
        return !in_array($this, [self::Refusee, self::OffreRecue, self::AEnvoyer], true);
    }

    /** Couleur du badge : la même que le composant BadgeStatut. */
    public function couleur(): string
    {
        return BadgeStatut::COULEURS[$this->value];
    }
}
