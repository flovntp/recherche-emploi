<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Candidature\Candidature;

/** Candidature telle que les outils de lecture la rendent : champs utiles, dates en AAAA-MM-JJ, aucun fichier ni contenu de PDF. */
final class VuesCandidature
{
    private const DATE = 'Y-m-d';
    private const DATE_HEURE = 'Y-m-d H:i';
    public const ECHANGES_MAX = 100;

    /** @return array<string, mixed> */
    public static function resume(Candidature $c, \DateTimeImmutable $maintenant): array
    {
        return [
            'id' => $c->getId(),
            'entreprise' => $c->getEntreprise(),
            'poste' => $c->getIntitule(),
            'statut' => $c->getStatut()->value,
            'date_envoi' => $c->getDateEnvoi()?->format(self::DATE),
            'relance_prevue' => $c->getRelancePrevue()?->format(self::DATE),
            'relance_due' => $c->relanceDue($maintenant),
            'date_entretien' => $c->getDateEntretien()?->format(self::DATE_HEURE),
            'mis_a_jour_le' => $c->getMajLe()->format(self::DATE_HEURE),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Candidature $c, \DateTimeImmutable $maintenant): array
    {
        $echanges = [];
        foreach ($c->getEchanges() as $echange) {
            $echanges[] = ['le' => $echange->getSurvenuLe()->format(self::DATE_HEURE), 'texte' => $echange->getTexte()];
            if (count($echanges) >= self::ECHANGES_MAX) {
                break;
            }
        }

        return self::resume($c, $maintenant) + [
            'lien_offre' => $c->getLien(),
            'source' => $c->getSource(),
            'contact' => $c->getContact(),
            'localisation' => $c->getLocalisation(),
            'remuneration_mensuelle' => $c->getRemunerationMensuelle(),
            'offre_id' => $c->getOffre()?->getId(),
            'notes' => $c->getNotes(),
            'echanges' => $echanges,
        ];
    }
}
