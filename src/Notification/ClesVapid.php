<?php

declare(strict_types=1);

namespace App\Notification;

use App\Configuration\CoffreSecrets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les clés VAPID (identité du serveur auprès des services push), lues dans le coffre : la privée y est chiffrée comme
 * les autres secrets. Le sujet VAPID est VAPID_SUJET (de préférence « mailto:vous@exemple.fr », ou une adresse https), sinon DEFAULT_URI.
 */
class ClesVapid
{
    public function __construct(
        private readonly CoffreSecrets $coffre,
        #[Autowire('%env(VAPID_SUJET)%')] private readonly string $sujetConfigure,
        #[Autowire('%env(DEFAULT_URI)%')] private readonly string $adresseParDefaut,
    ) {
    }

    public function publique(): ?string
    {
        return $this->coffre->lire(CoffreSecrets::VAPID_PUBLIC_KEY);
    }

    public function privee(): ?string
    {
        return $this->coffre->lire(CoffreSecrets::VAPID_PRIVATE_KEY);
    }

    public function sontConfigurees(): bool
    {
        return null !== $this->publique() && null !== $this->privee();
    }

    public function sujet(): string
    {
        $sujet = trim($this->sujetConfigure);

        return '' !== $sujet ? $sujet : trim($this->adresseParDefaut);
    }

    /**
     * @return array{subject: string, publicKey: string, privateKey: string}
     *
     * @throws ErreurPush
     */
    public function pourWebPush(): array
    {
        $publique = $this->publique();
        $privee = $this->privee();
        if (null === $publique || null === $privee) {
            throw new ErreurPush('Les notifications ne sont pas encore activées : touchez « Activer les notifications » sur un appareil.');
        }

        return ['subject' => $this->sujet(), 'publicKey' => $publique, 'privateKey' => $privee];
    }
}
