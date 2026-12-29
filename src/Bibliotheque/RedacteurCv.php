<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use App\Offre\Offre;
use App\Profil\Normalisation;
use App\Profil\ProfilExporteur;
use App\Profil\StockProfil;

/** Les appels à l'IA : CV de base d'un métier, puis CV adapté et lettre pour une offre. */
class RedacteurCv
{
    public function __construct(
        private readonly RegistreFournisseurs $ia,
        private readonly ProfilExporteur $exporteur,
        private readonly StockProfil $stockProfil,
    ) {
    }

    /**
     * @throws ErreurFournisseur
     * @throws ErreurBibliotheque profil vide
     */
    public function base(string $metier): ContenuCv
    {
        $reponse = $this->ia->actif()->demander(PromptsCv::base($metier, $this->profil()), SchemasCv::contenu());

        return ContenuCv::depuisTableau($reponse);
    }

    /**
     * @throws ErreurFournisseur
     * @throws ErreurBibliotheque profil vide
     */
    public function variante(string $metier, ContenuCv $base, Offre $offre, string $instructions = ''): VarianteGeneree
    {
        $prompt = PromptsCv::variante($metier, $base->versTableau(), $this->decrire($offre), $this->profil(), $instructions);
        $reponse = $this->ia->actif()->demander($prompt, SchemasCv::variante());
        $lettre = Normalisation::chaine($reponse['lettre'] ?? null) ?? throw new ErreurFournisseur('L\'IA n\'a pas rédigé de lettre : réessayez.');

        return new VarianteGeneree(ContenuCv::depuisTableau($reponse), $lettre, Normalisation::chaine($reponse['langue'] ?? null));
    }

    /** @return array<string, mixed> */
    private function profil(): array
    {
        $profil = $this->stockProfil->charger();
        if ($profil->sansMatierePourUnCv()) {
            throw new ErreurBibliotheque('Votre profil est vide : déposez votre CV dans « Profil » avant de générer un CV.');
        }

        return $this->exporteur->exporter($profil);
    }

    /** @return array<string, mixed> */
    private function decrire(Offre $offre): array
    {
        return [
            'intitule' => $offre->getIntitule(),
            'entreprise' => $offre->getEntreprise(),
            'lieu' => $offre->getLieuAffiche(),
            'contrat' => $offre->getContrat(),
            'description' => $offre->getDescription(),
        ];
    }
}
