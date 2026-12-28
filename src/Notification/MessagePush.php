<?php

declare(strict_types=1);

namespace App\Notification;

use App\Candidature\Candidature;
use App\Offre\Offre;

/**
 * Le message d'une notification push, tel que lu par public/sw.js (JSON) : titre, corps, url, icone, badge, tag.
 * L'url est toujours un chemin de l'appli construit côté serveur (jamais une donnée d'offre) : le service worker
 * refuse de toute façon une autre origine.
 */
final readonly class MessagePush
{
    public const ICONE = '/icones/icone-192.png';
    private const APERCU = 3;
    private const LONGUEUR_LIGNE = 90;
    /** 24 octets donnent exactement 32 caractères en base64, sans bourrage. */
    private const OCTETS_TOPIC = 24;

    public function __construct(
        public string $titre,
        public string $corps,
        public string $url,
        public string $tag,
    ) {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            throw new \InvalidArgumentException('L\'adresse d\'une notification est un chemin de l\'application (« /… »).');
        }
    }

    /**
     * « 3 nouvelles offres de <titre> » (« 1 nouvelle offre de … » au singulier) ; le corps cite les premières offres.
     *
     * @param list<Offre> $offres
     */
    public static function nouvellesOffres(string $titreRecherche, int $idRecherche, array $offres, string $url): self
    {
        $nombre = count($offres);
        $titre = sprintf('%d %s de %s', $nombre, $nombre > 1 ? 'nouvelles offres' : 'nouvelle offre', $titreRecherche);

        $lignes = array_map(static fn (Offre $o): string => null === $o->getEntreprise() ? $o->getIntitule() : $o->getIntitule().' — '.$o->getEntreprise(), $offres);

        return new self($titre, self::apercu($lignes), $url, 'recherche-'.$idRecherche);
    }

    /**
     * « 2 relances à faire » (« 1 relance à faire ») ; le corps cite les premières candidatures (entreprise, intitulé).
     *
     * @param list<Candidature> $candidatures
     */
    public static function relances(array $candidatures, string $url): self
    {
        $nombre = count($candidatures);
        $titre = sprintf('%d %s à faire', $nombre, $nombre > 1 ? 'relances' : 'relance');
        $lignes = array_map(static fn (Candidature $c): string => $c->getEntreprise().' — '.$c->getIntitule(), $candidatures);

        return new self($titre, self::apercu($lignes), $url, 'relances');
    }

    public function enJson(): string
    {
        return json_encode([
            'titre' => $this->titre,
            'corps' => $this->corps,
            'url' => $this->url,
            'icone' => self::ICONE,
            'badge' => self::ICONE,
            'tag' => $this->tag,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * L'en-tête Topic de l'envoi, dérivé du tag : toujours 32 caractères base64url (RFC 8030 §5.4). Un tag envoyé tel quel
     * peut être refusé (Apple : 400 BadWebPushTopic sur une longueur impossible en base64).
     */
    public function topic(): string
    {
        return strtr(base64_encode(substr(hash('sha256', $this->tag, true), 0, self::OCTETS_TOPIC)), '+/', '-_');
    }

    /** @param list<string> $lignes */
    private static function apercu(array $lignes): string
    {
        $citees = array_map(
            static fn (string $ligne): string => mb_strimwidth($ligne, 0, self::LONGUEUR_LIGNE, '…'),
            array_slice($lignes, 0, self::APERCU),
        );
        $reste = count($lignes) - self::APERCU;

        return implode("\n", $citees).($reste > 0 ? sprintf("\n… et %d de plus", $reste) : '');
    }
}
