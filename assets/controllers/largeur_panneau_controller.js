import { Controller } from '@hotwired/stimulus';

// Poignée du panneau de discussion sur ordinateur (R36) : glisser, flèches du clavier, double-clic pour la largeur d'origine.
// Les limites sont dans le CSS (clamp) : on demande une largeur, puis on lit celle que le panneau a vraiment prise.
const VARIABLE = '--largeur-discussion';
const CLE = 'discussion-largeur';
const PAS = 32;

export default class extends Controller {
    connect() {
        this.demander(this.lire());
    }

    get panneau() {
        return this.element.parentElement;
    }

    get largeur() {
        return Math.round(this.panneau.getBoundingClientRect().width);
    }

    // On part de la largeur et du point de saisie : le bord reste sous le pointeur, où que la poignée ait été prise.
    debut(ev) {
        if (0 !== ev.button) return;
        ev.preventDefault();
        this.element.focus({ preventScroll: true });
        this.element.setPointerCapture(ev.pointerId);
        this.depart = { x: ev.clientX, largeur: this.largeur };
    }

    bouger(ev) {
        if (this.depart) this.demander(this.depart.largeur + this.depart.x - ev.clientX);
    }

    // Un simple clic ne change rien : seule une largeur vraiment modifiée est gardée.
    fin() {
        if (!this.depart) return;
        const change = this.depart.largeur !== this.largeur;
        this.depart = null;
        if (change) this.garder();
    }

    touche(ev) {
        const demandes = { ArrowLeft: this.largeur + PAS, ArrowRight: this.largeur - PAS, Home: 0, End: window.innerWidth };
        if (!(ev.key in demandes)) return;
        ev.preventDefault();
        this.demander(demandes[ev.key]);
        this.garder();
    }

    origine() {
        this.demander(null);
        this.ecrire(null);
        this.annoncer();
    }

    demander(largeur) {
        const { style } = document.documentElement;
        if (null === largeur) style.removeProperty(VARIABLE);
        else style.setProperty(VARIABLE, `${Math.max(0, largeur)}px`);
    }

    garder() {
        this.demander(this.largeur);
        this.ecrire(this.largeur);
        this.annoncer();
    }

    // Valeurs lues par les lecteurs d'écran : les limites dépendent de la fenêtre, elles sont donc mesurées.
    annoncer() {
        const voulue = document.documentElement.style.getPropertyValue(VARIABLE);
        const mesurer = (largeur) => { this.demander(largeur); return this.largeur; };
        this.element.setAttribute('aria-valuemin', mesurer(0));
        this.element.setAttribute('aria-valuemax', mesurer(window.innerWidth));
        this.demander('' === voulue ? null : parseFloat(voulue));
        this.element.setAttribute('aria-valuenow', this.largeur);
    }

    // Stockage refusé par le navigateur : la largeur vaut alors pour la page en cours.
    lire() {
        try {
            return parseFloat(localStorage.getItem(CLE)) || null;
        } catch {
            return null;
        }
    }

    ecrire(largeur) {
        try {
            if (null === largeur) localStorage.removeItem(CLE);
            else localStorage.setItem(CLE, String(largeur));
        } catch { /* rien à garder */ }
    }
}
