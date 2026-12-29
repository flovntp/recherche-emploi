import { Controller } from '@hotwired/stimulus';
import { cloner, EVENEMENT_DEBUT, EVENEMENT_FIN, PREFIXE_EVENEMENT } from '../action_longue/icones.js';

// Action longue (R48) : à brancher sur un formulaire qui appelle l'IA (voir templates/components/action_longue.html.twig).
// Le bouton d'envoi reçoit une roue et se verrouille ; une notification en bas à droite (actions_en_cours_controller)
// montre l'action, le temps écoulé et la durée habituelle.
export default class extends Controller {
    // Case facultative qui, décochée, dit que l'envoi ne lance rien de long : rien n'est alors annoncé.
    static targets = ['condition'];

    static values = {
        libelle: String,
        duree: String,
        attente: String,
        fin: String,
        icone: { type: String, default: 'sparkles' },
        fournisseur: String,
        delai: { type: Number, default: 1500 },
    };

    // Formulaire non géré par Turbo : l'événement submit n'est pas annulé. Pour Turbo, turbo:submit-start prend le relais.
    soumis(event) {
        const bouton = event.submitter;
        setTimeout(() => { if (!event.defaultPrevented) this.demarrer(bouton); }, 0);
    }

    debut(event) {
        this.demarrer(event.detail.formSubmission.submitter);
    }

    fin(event) {
        const { fetchResponse, error } = event.detail;
        // Un formulaire refusé (422) n'est pas une fin réussie.
        this.terminer(Boolean(error) || !fetchResponse || fetchResponse.statusCode >= 400);
    }

    disconnect() {
        this.rendreBouton();
    }

    // Retour par le bouton « précédent » : la page revient figée en attente, on la libère.
    reprise(event) {
        if (event.persisted) this.terminer(false);
    }

    rienALancer() {
        return this.hasConditionTarget && !this.conditionTarget.checked;
    }

    demarrer(bouton) {
        if (this.id || this.rienALancer()) return;
        this.id = `al-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
        this.bouton = bouton || this.element.querySelector('[type="submit"]');
        // Un bouton d'envoi peut avoir son propre libellé : le formulaire porte alors plusieurs actions.
        const libelle = this.bouton?.dataset.actionLongueLibelle;
        this.mettreEnAttente();
        if (libelle) this.verrouillerLesAutres();
        this.annoncer(EVENEMENT_DEBUT, {
            libelle: (libelle || this.libelleValue).replace('{fournisseur}', this.fournisseurValue || 'L’IA'),
            duree: this.dureeValue,
            fin: this.finValue,
            icone: this.iconeValue,
            delai: this.delaiValue,
            debut: Date.now(),
        });
    }

    terminer(echec) {
        if (!this.id) return;
        this.annoncer(EVENEMENT_FIN, { echec });
        this.rendreBouton();
        this.id = null;
    }

    annoncer(type, detail) {
        this.dispatch(type, { target: window, prefix: PREFIXE_EVENEMENT, detail: { id: this.id, ...detail } });
    }

    // Roue + libellé d'attente ; la largeur d'origine est gardée pour que le bouton ne saute pas.
    mettreEnAttente() {
        const bouton = this.bouton;
        if (!bouton) return;
        const texte = this.attenteValue || bouton.textContent.trim();
        this.contenuInitial = Array.from(bouton.childNodes);
        bouton.style.minWidth = `${bouton.offsetWidth}px`;
        const roue = document.createElement('span');
        roue.className = 'roue';
        roue.setAttribute('aria-hidden', 'true');
        const svg = cloner('roue');
        if (svg) roue.append(svg);
        bouton.replaceChildren(roue, texte);
        bouton.setAttribute('aria-busy', 'true');
        bouton.disabled = true;
    }

    verrouillerLesAutres() {
        this.autres = Array.from(this.element.querySelectorAll('button')).filter((b) => b !== this.bouton && !b.disabled);
        this.autres.forEach((b) => { b.disabled = true; });
    }

    rendreBouton() {
        this.autres?.forEach((b) => { b.disabled = false; });
        this.autres = null;
        const bouton = this.bouton;
        if (!bouton || !this.contenuInitial) return;
        bouton.replaceChildren(...this.contenuInitial);
        bouton.style.minWidth = '';
        bouton.removeAttribute('aria-busy');
        bouton.disabled = false;
        this.contenuInitial = null;
    }
}
