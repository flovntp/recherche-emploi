<?php

declare(strict_types=1);

namespace App\Ia;

/** Extrait le premier objet ou tableau JSON d'une réponse, même entouré de texte ou de blocs de code. */
final class ExtracteurJson
{
    /**
     * @return array<mixed>
     *
     * @throws ErreurFournisseur
     */
    public function extraire(string $texte): array
    {
        $texte = trim($texte);
        $direct = $this->decoder($texte);
        if (null !== $direct) {
            return $direct;
        }

        $debut = 0;
        $longueur = strlen($texte);
        while ($debut < $longueur) {
            $position = strcspn($texte, '{[', $debut);
            $debut += $position;
            if ($debut >= $longueur) {
                break;
            }
            $fin = $this->finBloc($texte, $debut);
            $decode = null === $fin ? null : $this->decoder(substr($texte, $debut, $fin - $debut + 1));
            if (null !== $decode) {
                return $decode;
            }
            ++$debut;
        }

        throw ErreurFournisseur::reponseInvalide('aucun JSON trouvé', $texte);
    }

    /** @return array<mixed>|null */
    private function decoder(string $json): ?array
    {
        $json = trim($json);
        if ('' === $json || !in_array($json[0], ['{', '['], true)) {
            return null;
        }
        $decode = json_decode($json, true);

        return is_array($decode) ? $decode : null;
    }

    /** Position de l'accolade ou du crochet fermant qui équilibre celui de $debut (chaînes JSON respectées). */
    private function finBloc(string $texte, int $debut): ?int
    {
        $profondeur = 0;
        $dansChaine = false;
        $echappe = false;
        for ($i = $debut, $n = strlen($texte); $i < $n; ++$i) {
            $c = $texte[$i];
            if ($dansChaine) {
                [$dansChaine, $echappe] = [!('"' === $c && !$echappe), '\\' === $c && !$echappe];
                continue;
            }
            if ('"' === $c) {
                $dansChaine = true;
            } elseif ('{' === $c || '[' === $c) {
                ++$profondeur;
            } elseif (('}' === $c || ']' === $c) && 0 === --$profondeur) {
                return $i;
            }
        }

        return null;
    }
}
