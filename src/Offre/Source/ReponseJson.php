<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\ErreurSource;
use App\Offre\HtmlEnTexte;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Lit une réponse JSON de source ; les erreurs ne citent jamais l'adresse (elle peut contenir une clé d'API). */
final class ReponseJson
{
    private const SANS_CONTENU = 204;

    /**
     * @return array<mixed> tableau vide si la source répond « aucun résultat » (204)
     *
     * @throws ErreurSource
     */
    public static function lire(ResponseInterface $reponse, string $nomSource): array
    {
        try {
            if (self::SANS_CONTENU === $reponse->getStatusCode()) {
                return [];
            }

            return $reponse->toArray();
        } catch (HttpExceptionInterface $e) {
            throw new ErreurSource(sprintf('%s a répondu une erreur (HTTP %d).', $nomSource, $e->getResponse()->getStatusCode()), 0, $e);
        } catch (TransportExceptionInterface $e) {
            throw new ErreurSource(sprintf('%s est injoignable.', $nomSource), 0, $e);
        } catch (\Throwable $e) {
            throw new ErreurSource(sprintf('%s a renvoyé une réponse illisible.', $nomSource), 0, $e);
        }
    }

    /** Date ISO 8601 de la source (ou horodatage Unix en secondes), ou null si absente ou illisible. */
    public static function date(mixed $valeur): ?\DateTimeImmutable
    {
        if (is_int($valeur) && $valeur > 0) {
            return (new \DateTimeImmutable())->setTimestamp($valeur);
        }
        if (!is_string($valeur) || '' === $valeur) {
            return null;
        }
        try {
            return new \DateTimeImmutable($valeur);
        } catch (\Exception) {
            return null;
        }
    }

    /** Adresse http(s) valide, sinon null (jamais de schéma « javascript: » dans un lien affiché). */
    public static function url(mixed $valeur): ?string
    {
        $url = self::texte($valeur);

        return null !== $url && 1 === preg_match('#^https?://#i', $url) ? $url : null;
    }

    /** Texte long d'une annonce (HTML converti, sauts de ligne gardés), ou null s'il est vide. */
    public static function texteLong(mixed $valeur): ?string
    {
        $texte = is_string($valeur) ? HtmlEnTexte::convertir($valeur) : '';

        return '' === $texte ? null : $texte;
    }

    /** Texte nettoyé, ou null s'il est vide. */
    public static function texte(mixed $valeur): ?string
    {
        if (!is_string($valeur) && !is_int($valeur)) {
            return null;
        }
        $texte = trim(html_entity_decode(strip_tags((string) $valeur)));

        return '' === $texte ? null : $texte;
    }
}
