<?php

declare(strict_types=1);

namespace App\Ia;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Un fournisseur d'IA. Ajouter un fournisseur = une classe qui implémente cette interface :
 * le tag est posé automatiquement.
 */
#[AutoconfigureTag(FournisseurIa::TAG)]
interface FournisseurIa
{
    public const TAG = 'app.fournisseur_ia';

    /** Identifiant stable, utilisé en base et dans les formulaires (ex. « claude »). */
    public function identifiant(): string;

    /** Nom lisible (ex. « Claude Code »). */
    public function nom(): string;

    /** Le programme est-il installé et trouvable ? (ne dit pas s'il est connecté) */
    public function disponible(): bool;

    /** Fait un aller-retour minimal pour vérifier installation et connexion. Ne lève jamais d'exception. */
    public function testerConnexion(): ResultatTest;

    /**
     * Envoie le prompt et renvoie le JSON de la réponse, extrait puis validé contre le schéma.
     *
     * @param array<string, mixed> $schema schéma JSON attendu (sous-ensemble : type, properties, required, items, enum)
     *
     * @return array<mixed>
     *
     * @throws ErreurFournisseur CLI absente, non connectée, délai dépassé ou réponse invalide
     */
    public function demander(string $prompt, array $schema): array;
}
