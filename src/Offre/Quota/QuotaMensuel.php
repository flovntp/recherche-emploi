<?php

declare(strict_types=1);

namespace App\Offre\Quota;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Compteur d'appels par mois calendaire et mémoire du dernier appel par critère, pour les sources à quota. Persisté en base. */
class QuotaMensuel
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
    ) {
    }

    /** Appels déjà faits à cette source pendant le mois en cours. */
    public function utilises(string $source): int
    {
        return $this->ligne($source, $this->cleMois())->getAppels();
    }

    public function noterAppel(string $source): void
    {
        $ligne = $this->ligne($source, $this->cleMois());
        $ligne->setAppels($ligne->getAppels() + 1);
        $this->enregistrer();
    }

    /** La source a elle-même dit « quota dépassé » (HTTP 429) : le mois est considéré épuisé. */
    public function saturer(string $source, int $quota): void
    {
        $ligne = $this->ligne($source, $this->cleMois());
        $ligne->setAppels(max($ligne->getAppels(), $quota));
        $this->enregistrer();
    }

    public function dernierAppel(string $source, string $critere): ?\DateTimeImmutable
    {
        return $this->ligne($source, 'critere:'.$critere)->getDernierLe();
    }

    public function noterAppelCritere(string $source, string $critere): void
    {
        $this->ligne($source, 'critere:'.$critere)->setDernierLe($this->horloge->now());
        $this->enregistrer();
    }

    private function cleMois(): string
    {
        return 'mois:'.$this->horloge->now()->format('Y-m');
    }

    protected function ligne(string $source, string $cle): AppelSource
    {
        $ligne = $this->em->find(AppelSource::class, ['source' => $source, 'cle' => $cle]);
        if (null === $ligne) {
            $ligne = new AppelSource($source, $cle);
            $this->em->persist($ligne);
        }

        return $ligne;
    }

    protected function enregistrer(): void
    {
        $this->em->flush();
    }
}
