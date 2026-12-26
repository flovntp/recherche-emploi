import { Controller } from '@hotwired/stimulus';
import { cloner, formaterDuree } from '../action_longue/icones.js';

const CLE_STOCKAGE = 'action-longue';
const TEXTE_ECHEC = 'L’opération n’a pas abouti.';

// Notifications « action longue » en bas à droite (R48). L'élément est data-turbo-permanent : il survit à la navigation Turbo.
// Il n'affiche que des faits : action, fournisseur, temps écoulé, durée habituelle. Aucune étape inventée.
export default class extends Controller {
    static targets = ['modele'];

    connect() {
        this.actions = new Map();
        // Une page complète vient d'arriver (soumission sans Turbo) : la réponse est là, plus rien n'est en cours.
        sessionStorage.removeItem(CLE_STOCKAGE);
    }

    disconnect() {
        clearInterval(this.horloge);
    }

    ajouter({ detail }) {
        if (!detail.libelle) return;
        sessionStorage.setItem(CLE_STOCKAGE, JSON.stringify({ id: detail.id, debut: detail.debut }));
        const action = { detail, element: null };
        action.attente = setTimeout(() => this.afficher(action), detail.delai);
        this.actions.set(detail.id, action);
    }

    terminer({ detail }) {
        const action = this.actions.get(detail.id);
        if (!action) return;
        sessionStorage.removeItem(CLE_STOCKAGE);
        if (detail.echec && action.element) {
            this.passerEnEchec(action);
            return;
        }
        this.retirer(detail.id);
    }

    fermer(event) {
        const element = event.currentTarget.closest('.action-notif');
        const id = Array.from(this.actions.keys()).find((cle) => this.actions.get(cle).element === element);
        this.retirer(id);
    }

    afficher(action) {
        const element = this.modeleTarget.content.firstElementChild.cloneNode(true);
        const { detail } = action;
        this.remplir(element, 'icone', cloner(detail.icone));
        this.remplir(element, 'roue', cloner('roue'));
        element.querySelector('[data-role="texte"]').textContent = detail.libelle;
        element.querySelector('[data-role="duree"]').textContent = detail.duree ? `En général ${detail.duree}.` : '';
        action.element = element;
        this.element.append(element);
        this.majMinuteurs();
        this.horloge ??= setInterval(() => this.majMinuteurs(), 1000);
    }

    remplir(element, role, svg) {
        if (svg) element.querySelector(`[data-role="${role}"]`).replaceChildren(svg);
    }

    passerEnEchec(action) {
        const element = action.element;
        element.dataset.etat = 'echec';
        element.querySelector('[data-role="texte"]').textContent = TEXTE_ECHEC;
        element.querySelector('[data-role="duree"]').textContent = '';
        element.querySelector('[data-role="roue"]').remove();
        element.querySelector('[data-role="minuteur"]').textContent = '';
        this.remplir(element, 'icone', cloner('echec'));
        element.querySelector('[data-role="fermer"]').hidden = false;
    }

    retirer(id) {
        const action = this.actions.get(id);
        if (!action) return;
        clearTimeout(action.attente);
        if (action.element) action.element.remove();
        this.actions.delete(id);
        if (this.actions.size === 0) {
            clearInterval(this.horloge);
            this.horloge = null;
        }
    }

    majMinuteurs() {
        this.actions.forEach(({ element, detail }) => {
            if (element && element.dataset.etat !== 'echec') {
                element.querySelector('[data-role="minuteur"]').textContent = formaterDuree(Date.now() - detail.debut);
            }
        });
    }
}
