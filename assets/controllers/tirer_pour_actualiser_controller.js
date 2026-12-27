import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';

const SEUIL = 70; // px de déplacement du doigt au-delà desquels on actualise
const PLAFOND = 60; // déplacement maximal de l'indicateur (résistance : moitié du geste)
const CHAMPS = 'input, textarea, select, [contenteditable]';
const BLOQUANTS = 'dialog[open], #panneau-discussion:not([hidden])';

// Geste « tirer vers le bas pour actualiser », recréé pour l'app posée sur l'écran d'accueil (sans barre Safari).
export default class extends Controller {
    connect() {
        this.depart = null;
        this.tire = false;
        this.actualise = false;
        this.debut = (e) => this.commencer(e);
        this.mouvement = (e) => this.glisser(e);
        this.fin = () => this.relacher();
        this.apresChargement = () => this.retirer();
        document.addEventListener('touchstart', this.debut, { passive: true });
        document.addEventListener('touchmove', this.mouvement, { passive: false });
        document.addEventListener('touchend', this.fin);
        document.addEventListener('touchcancel', this.fin);
        document.addEventListener('turbo:load', this.apresChargement);
    }

    disconnect() {
        document.removeEventListener('touchstart', this.debut);
        document.removeEventListener('touchmove', this.mouvement);
        document.removeEventListener('touchend', this.fin);
        document.removeEventListener('touchcancel', this.fin);
        document.removeEventListener('turbo:load', this.apresChargement);
        this.retirer();
    }

    estInstallee() {
        return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    }

    commencer(e) {
        this.depart = null;
        if (this.actualise || e.touches.length !== 1 || !this.estInstallee() || window.scrollY > 0) return;
        if (this.toucheExclu(e.target)) return;
        this.depart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    }

    toucheExclu(cible) {
        if (!(cible instanceof Element)) return true;
        if (cible.closest(CHAMPS) || cible.closest(BLOQUANTS)) return true;
        for (let el = cible; el && el !== document.body; el = el.parentElement) {
            const defilement = getComputedStyle(el).overflowY;
            if ((defilement === 'auto' || defilement === 'scroll') && el.scrollTop > 0) return true;
        }
        return false;
    }

    glisser(e) {
        if (!this.depart || this.actualise) return;
        const dx = e.touches[0].clientX - this.depart.x;
        const dy = e.touches[0].clientY - this.depart.y;
        if (!this.tire) {
            if (dy <= 0 || Math.abs(dx) > Math.abs(dy)) {
                if (dy < -5 || Math.abs(dx) > 10) this.depart = null;
                return;
            }
            this.tire = true;
        }
        e.preventDefault();
        this.deplacer(dy);
    }

    deplacer(dy) {
        const indicateur = this.indicateur();
        const decalage = Math.min(dy / 2, PLAFOND);
        indicateur.dataset.etat = 'tire';
        indicateur.style.opacity = String(Math.min(1, decalage / 30));
        indicateur.style.transform = `translate(-50%, calc(-100% + ${decalage + 40}px))`;
        indicateur.querySelector('.tirer-texte').textContent = dy >= SEUIL ? 'Relâcher pour actualiser' : 'Tirer pour actualiser';
        this.pret = dy >= SEUIL;
    }

    relacher() {
        const etaitTire = this.tire;
        this.tire = false;
        this.depart = null;
        if (!etaitTire) return;
        if (this.pret && !this.saisieModifiee()) this.actualiser();
        else this.remonter();
        this.pret = false;
    }

    actualiser() {
        this.actualise = true;
        const indicateur = this.indicateur();
        indicateur.dataset.etat = 'actualisation';
        indicateur.style.opacity = '1';
        indicateur.style.transform = 'translate(-50%, 8px)';
        indicateur.querySelector('.tirer-texte').textContent = 'Actualisation…';
        visit(window.location.href, { action: 'replace' });
    }

    remonter() {
        if (!this.element_) return;
        this.element_.dataset.etat = 'retour';
        this.element_.style.opacity = '0';
        this.element_.style.transform = 'translate(-50%, -100%)';
        setTimeout(() => { if (!this.actualise) this.retirer(); }, 220);
    }

    // Une saisie en cours ne doit jamais être perdue.
    saisieModifiee() {
        return [...document.querySelectorAll('form input, form textarea, form select')].some((c) => {
            if (c.type === 'checkbox' || c.type === 'radio') return c.checked !== c.defaultChecked;
            if (c.tagName === 'SELECT') return [...c.options].some((o) => o.selected !== o.defaultSelected);
            if (['hidden', 'submit', 'button', 'file'].includes(c.type)) return false;
            return c.value !== c.defaultValue;
        });
    }

    indicateur() {
        if (this.element_) return this.element_;
        const el = document.createElement('div');
        el.className = 'tirer-actualiser';
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="tirer-roue" aria-hidden="true"></span><span class="tirer-texte"></span>';
        document.body.append(el);
        this.element_ = el;
        return el;
    }

    retirer() {
        this.actualise = false;
        this.pret = false;
        if (this.element_) this.element_.remove();
        this.element_ = null;
    }
}
