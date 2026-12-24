<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Validation d'un sous-ensemble de JSON Schema : type, enum, properties, required, items.
 * Suffisant pour contrôler la forme des réponses des IA ; les clés inconnues sont tolérées.
 */
final class ValidateurSchema
{
    /**
     * @param array<mixed>         $donnees
     * @param array<string, mixed> $schema
     *
     * @throws ErreurFournisseur
     */
    public function valider(array $donnees, array $schema): void
    {
        $erreurs = $this->erreurs($donnees, $schema, 'réponse');
        if ([] !== $erreurs) {
            throw ErreurFournisseur::reponseInvalide(implode(' ; ', array_slice($erreurs, 0, 3)));
        }
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    public function erreurs(mixed $valeur, array $schema, string $chemin): array
    {
        if (isset($schema['type']) && !$this->typeCorrect($valeur, $schema['type'])) {
            return [sprintf('« %s » n\'a pas le type %s', $chemin, implode('|', (array) $schema['type']))];
        }
        if (isset($schema['enum']) && !in_array($valeur, $schema['enum'], true)) {
            return [sprintf('« %s » doit valoir l\'une de : %s', $chemin, implode(', ', array_map('strval', $schema['enum'])))];
        }
        if (!is_array($valeur)) {
            return [];
        }

        return array_merge($this->erreursObjet($valeur, $schema, $chemin), $this->erreursListe($valeur, $schema, $chemin));
    }

    /**
     * @param array<mixed>         $valeur
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private function erreursObjet(array $valeur, array $schema, string $chemin): array
    {
        $erreurs = [];
        foreach ($schema['required'] ?? [] as $cle) {
            if (!array_key_exists($cle, $valeur)) {
                $erreurs[] = sprintf('« %s.%s » est manquant', $chemin, $cle);
            }
        }
        foreach ($schema['properties'] ?? [] as $cle => $sousSchema) {
            if (array_key_exists($cle, $valeur)) {
                $erreurs = array_merge($erreurs, $this->erreurs($valeur[$cle], $sousSchema, $chemin.'.'.$cle));
            }
        }

        return $erreurs;
    }

    /**
     * @param array<mixed>         $valeur
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private function erreursListe(array $valeur, array $schema, string $chemin): array
    {
        $erreurs = [];
        if (isset($schema['items']) && array_is_list($valeur)) {
            foreach ($valeur as $i => $element) {
                $erreurs = array_merge($erreurs, $this->erreurs($element, $schema['items'], sprintf('%s[%d]', $chemin, $i)));
            }
        }

        return $erreurs;
    }

    /** @param string|list<string> $types */
    private function typeCorrect(mixed $valeur, string|array $types): bool
    {
        foreach ((array) $types as $type) {
            if ($this->estDuType($valeur, $type)) {
                return true;
            }
        }

        return false;
    }

    private function estDuType(mixed $valeur, string $type): bool
    {
        return match ($type) {
            'object' => is_array($valeur) && ([] === $valeur || !array_is_list($valeur)),
            'array' => is_array($valeur) && array_is_list($valeur),
            'string' => is_string($valeur),
            'integer' => is_int($valeur),
            'number' => is_int($valeur) || is_float($valeur),
            'boolean' => is_bool($valeur),
            'null' => null === $valeur,
            default => true,
        };
    }
}
