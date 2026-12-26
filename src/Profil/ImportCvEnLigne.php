<?php

declare(strict_types=1);

namespace App\Profil;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Récupère le texte d'un CV publié en ligne (page web ou PDF). Optionnel : une simple page, pas de navigateur. */
class ImportCvEnLigne
{
    private const TAILLE_MAX = 5 * 1024 * 1024;
    private const TEXTE_MAX = 60000;
    private const HOTES_LINKEDIN = ['linkedin.com', 'lnkd.in'];
    private const MESSAGE_RESEAU_LOCAL = 'Les adresses du réseau local ne sont pas autorisées.';

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly LecteurPdf $lecteurPdf,
    ) {
    }

    /** @throws ErreurProfil */
    public function texte(string $url): string
    {
        $this->verifierUrl($url);
        try {
            $reponse = $this->client->request('GET', $url, [
                'on_progress' => static function (int $telecharge): void {
                    if ($telecharge > self::TAILLE_MAX) {
                        throw new \RuntimeException('trop volumineux');
                    }
                },
            ]);
            $contenu = $reponse->getContent();
            $type = $reponse->getHeaders()['content-type'][0] ?? '';
        } catch (ExceptionInterface|\RuntimeException $e) {
            // NoPrivateNetworkHttpClient : « Host/IP "…" is blocked for "…" » (IP résolue ou redirection).
            if (str_contains($e->getMessage(), 'is blocked for')) {
                throw new ErreurProfil(self::MESSAGE_RESEAU_LOCAL);
            }
            throw new ErreurProfil('Impossible de récupérer cette page : '.$e->getMessage());
        }

        return str_contains($type, 'pdf') || str_starts_with($contenu, '%PDF-')
            ? $this->lecteurPdf->texte($contenu)
            : $this->htmlVersTexte($contenu);
    }

    private function verifierUrl(string $url): void
    {
        $analyse = parse_url($url);
        $hote = strtolower((string) ($analyse['host'] ?? ''));
        if (!in_array(strtolower((string) ($analyse['scheme'] ?? '')), ['http', 'https'], true) || '' === $hote) {
            throw new ErreurProfil('L\'adresse doit commencer par http:// ou https://.');
        }
        if ($this->hoteLinkedin($hote)) {
            throw new ErreurLinkedin();
        }
        if ($this->hoteInterne($hote)) {
            throw new ErreurProfil(self::MESSAGE_RESEAU_LOCAL);
        }
    }

    /** linkedin.com, ses sous-domaines et son raccourci lnkd.in : jamais récupérés (conditions d'utilisation de LinkedIn). */
    private function hoteLinkedin(string $hote): bool
    {
        $hote = rtrim($hote, '.');

        foreach (self::HOTES_LINKEDIN as $domaine) {
            if ($hote === $domaine || str_ends_with($hote, '.'.$domaine)) {
                return true;
            }
        }

        return false;
    }

    /** Contrôle textuel (message précoce) : localhost, IP privée ou réservée, y compris écrite en entier (2130706433). */
    private function hoteInterne(string $hote): bool
    {
        $hote = rtrim(trim($hote, '[]'), '.');
        if ('localhost' === $hote || str_ends_with($hote, '.localhost')) {
            return true;
        }
        if (ctype_digit($hote) || 1 === preg_match('/^0x[0-9a-f]+$/', $hote)) {
            $hote = long2ip((int) (str_starts_with($hote, '0x') ? hexdec($hote) : $hote)) ?: $hote;
        }
        $drapeaux = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        return false !== filter_var($hote, FILTER_VALIDATE_IP) && false === filter_var($hote, FILTER_VALIDATE_IP, $drapeaux);
    }

    private function htmlVersTexte(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html) ?? $html;
        $texte = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texte = trim((string) preg_replace(["/[ \t\xC2\xA0]+/", "/\s*\n\s*/"], [' ', "\n"], $texte));
        if (mb_strlen($texte) < 40) {
            throw new ErreurProfil('Cette page ne contient pas assez de texte (page chargée par JavaScript ?).');
        }

        return mb_substr($texte, 0, self::TEXTE_MAX);
    }
}
