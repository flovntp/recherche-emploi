import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';
import { cache } from '@hotwired/turbo';
import { brancherFilRetour } from './fil_retour.js';
import { brancherHautEcran } from './haut_ecran.js';
import { brancherHauteursOffres } from './hauteurs_offres.js';
import { brancherLiensSafari } from './liens_safari.js';
import { brancherRetraitOffre } from './retrait_offre.js';

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');

brancherHautEcran();
brancherLiensSafari();
brancherFilRetour();
brancherRetraitOffre();
brancherHauteursOffres();
// Un cœur touché dans Favoris doit se voir en revenant à la liste : Turbo ne vide pas seul ses copies de pages après une réponse Turbo Stream.
document.addEventListener('turbo:submit-end', ({ detail }) => {
    if (!detail.formSubmission.isSafe) cache.clear();
});
