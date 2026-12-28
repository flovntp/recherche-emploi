import { Controller } from '@hotwired/stimulus';
import { cloner, formaterDuree } from '../action_longue/icones.js';

const CLE_STOCKAGE = 'action-longue';
const TEXTE_ECHEC = 'L’opération n’a pas abouti.';
const TEXTE_FIN = 'Terminé.';
const AFFICHAGE_MINIMUM = 10000; // une notification reste au moins 10 s à l'écran
const DELAI_APRES_FIN = 3000; // puis se ferme 3 s après être passée à « terminé »
const DUREE_FONDU = 400; // doit suivre la transition de .action-notif[data-etat="sortie"] dans app.css

// Notifications « action longue » en bas à droite (R48). L'élément est data-turbo-permanent : il survit à la navigation Turbo.
// Il n'affiche que des faits : action, fournisseur, temps écoulé, durée habituelle. Aucune étape inventée.
export default class extends Controller {
    static targets = ['modele'];

    // Turbo déplace l'élément permanent à chaque rendu : Stimulus garde la même instance, la liste des actions survit.
    connect() {
        this.actions ??= new Map();
        if (this.actions.size > 0) this.horloge ??= setInterval(() => this.majMinuteurs(), 1000);
        // Une page complète vient d'arriver (soumission sans Turbo) : la réponse est là, plus rien n'est en cours.
        sessionStorage.removeItem(CLE_STOCKAGE);
    }

    disconnect() {
        clearInterval(this.horloge);
        this.horloge = null;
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
        if (action.element) {
            this.passerEnFin(action);
            return;
        }
        this.retirer(detail.id);
    }

    // L'élément est retiré directement : après un rendu Turbo, connect() a pu vider this.actions alors que la notification reste affichée.
    fermer(event) {
        const element = event.currentTarget.closest('.action-notif');
        const id = Array.from(this.actions.keys()).find((cle) => this.actions.get(cle).element === element);
        this.retirer(id);
        element?.remove();
    }

    afficher(action) {
        const element = this.modeleTarget.content.firstElementChild.cloneNode(true);
        const { detail } = action;
        this.remplir(element, 'icone', cloner(detail.icone));
        this.remplir(element, 'roue', cloner('roue'));
        element.querySelector('[data-role="texte"]').textContent = detail.libelle;
        element.querySelector('[data-role="duree"]').textContent = detail.duree ? `En général ${detail.duree}.` : '';
        action.element = element;
        action.afficheeLe = Date.now();
        this.element.append(element);
        this.majMinuteurs();
        this.horloge ??= setInterval(() => this.majMinuteurs(), 1000);
    }

    remplir(element, role, svg) {
        if (svg) element.querySelector(`[data-role="${role}"]`).replaceChildren(svg);
    }

    passerEnEchec(action) {
        this.figer(action.element, 'echec', TEXTE_ECHEC, 'echec');
    }

    // Succès : l'info remplace la roue, puis fermeture en fondu 3 s plus tard, sans descendre sous 10 s d'affichage.
    passerEnFin(action) {
        const element = action.element;
        this.figer(element, 'fin', action.detail.fin || TEXTE_FIN, 'succes');
        element.querySelector('[data-role="duree"]').textContent = `En ${formaterDuree(Date.now() - action.detail.debut)}.`;
        const reste = Math.max(DELAI_APRES_FIN, action.afficheeLe + AFFICHAGE_MINIMUM - Date.now());
        action.fermeture = setTimeout(() => this.fondre(action.detail.id, element), reste);
    }

    fondre(id, element) {
        element.dataset.etat = 'sortie';
        setTimeout(() => {
            this.retirer(id);
            element.remove();
        }, DUREE_FONDU);
    }

    // État final (fin ou échec) : plus de roue ni de minuteur, l'icône et le texte disent le résultat, la croix apparaît.
    figer(element, etat, texte, icone) {
        element.dataset.etat = etat;
        element.querySelector('[data-role="texte"]').textContent = texte;
        element.querySelector('[data-role="duree"]').textContent = '';
        element.querySelector('[data-role="roue"]')?.remove();
        element.querySelector('[data-role="minuteur"]').textContent = '';
        this.remplir(element, 'icone', cloner(icone));
        element.querySelector('[data-role="fermer"]').hidden = false;
    }

    retirer(id) {
        const action = this.actions.get(id);
        if (!action) return;
        clearTimeout(action.attente);
        clearTimeout(action.fermeture);
        if (action.element) action.element.remove();
        this.actions.delete(id);
        if (this.actions.size === 0) {
            clearInterval(this.horloge);
            this.horloge = null;
        }
    }

    majMinuteurs() {
        this.actions.forEach(({ element, detail }) => {
            if (element && element.dataset.etat === 'cours') {
                element.querySelector('[data-role="minuteur"]').textContent = formaterDuree(Date.now() - detail.debut);
            }
        });
    }
}
