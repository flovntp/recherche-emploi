<?php

declare(strict_types=1);

namespace App\Discussion;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** Une page de l'appli depuis laquelle la discussion peut être ouverte ; la valeur est la clé du sujet « page:CLE ». */
#[Exclude]
enum PageDiscussion: string
{
    case Offres = 'offres';
    case Favoris = 'favoris';
    case Suivi = 'suivi';
    case TableauDeBord = 'tableau-de-bord';
    case Profil = 'profil';
    case Cv = 'cv';
    case Recherches = 'recherches';
    case Evenements = 'evenements';
    case Exports = 'exports';
    case Reglages = 'reglages';

    public function libelle(): string
    {
        return match ($this) {
            self::Offres => 'Offres',
            self::Favoris => 'Favoris',
            self::Suivi => 'Suivi des candidatures',
            self::TableauDeBord => 'Tableau de bord',
            self::Profil => 'Profil',
            self::Cv => 'CV',
            self::Recherches => 'Recherches',
            self::Evenements => 'Événements',
            self::Exports => 'Exports',
            self::Reglages => 'Réglages',
        };
    }

    /** Pour l'IA : ce que la page montre et, s'il existe, l'outil de lecture qui donne les mêmes données. */
    public function indication(): string
    {
        return match ($this) {
            self::Offres => 'La page liste les offres trouvées par la veille. Pour les lire : chercher_offres.',
            self::Favoris => 'La page liste les offres mises en favori. chercher_offres lit les offres de la veille, sans distinguer les favoris.',
            self::Suivi => 'La page liste les candidatures suivies. Pour les lire : lister_candidatures, lire_candidature, relances_dues.',
            self::TableauDeBord => 'La page montre les chiffres du suivi et les relances à faire. Pour les lire : tableau_de_bord, relances_dues.',
            self::Profil => 'La page montre le profil : identité, expériences, compétences, formations et langues. Pour le lire : lire_profil.',
            self::Cv => 'La page montre la bibliothèque de CV : les métiers et leurs variantes par offre. Pour la lire : lister_bibliotheque.',
            self::Recherches => 'La page liste les recherches d\'offres enregistrées. Pour les lire : lister_recherches.',
            self::Evenements => 'La page liste des événements professionnels. Aucun outil ne permet de les lire.',
            self::Exports => 'La page sert à exporter les démarches en CSV ou en récapitulatif PDF. Aucun outil ne fait l\'export.',
            self::Reglages => 'La page règle l\'appli. Les clés et les jetons ne se traitent jamais dans la discussion : ils se saisissent dans Réglages.',
        };
    }
}
