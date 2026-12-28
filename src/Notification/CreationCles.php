<?php

declare(strict_types=1);

namespace App\Notification;

use App\Configuration\CoffreSecrets;
use App\Configuration\ErreurSecret;
use App\Configuration\TableSecrets;
use Doctrine\ORM\EntityManagerInterface;
use Minishlink\WebPush\VAPID;

/** Création des clés VAPID, par l'appli (premier abonnement) ou par la commande. */
class CreationCles
{
    private const NOMS = [CoffreSecrets::VAPID_PRIVATE_KEY, CoffreSecrets::VAPID_PUBLIC_KEY];

    public function __construct(
        private readonly CoffreSecrets $coffre,
        private readonly TableSecrets $table,
        private readonly AbonnementPushRepository $abonnements,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Vrai dès qu'une des clés est là, même illisible (clé de chiffrement perdue) : une valeur en base ne doit
     * pas passer pour absente, sinon elle serait écrasée.
     */
    public function existent(): bool
    {
        foreach (self::NOMS as $nom) {
            if (null !== $this->coffre->lire($nom) || null !== $this->table->lire($nom)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ne remplace jamais rien.
     *
     * @return bool vrai si les clés viennent d'être créées, faux si elles existaient
     *
     * @throws ErreurSecret
     */
    public function creerSiAbsentes(): bool
    {
        if ($this->existent()) {
            return false;
        }
        $this->remplacer();

        return true;
    }

    /**
     * Crée de nouvelles clés et retire les abonnements faits avec les anciennes (ils ne peuvent plus recevoir).
     *
     * @throws ErreurSecret
     */
    public function remplacer(): void
    {
        $cles = VAPID::createVapidKeys();
        $this->coffre->enregistrer(CoffreSecrets::VAPID_PRIVATE_KEY, $cles['privateKey']);
        $this->coffre->enregistrer(CoffreSecrets::VAPID_PUBLIC_KEY, $cles['publicKey']);
        foreach ($this->abonnements->tous() as $abonnement) {
            $this->em->remove($abonnement);
        }
        $this->em->flush();
    }
}
