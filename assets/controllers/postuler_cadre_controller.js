import { Controller } from '@hotwired/stimulus';

const TEXTE_ATTENTE = 'Chargement…';
const TEXTE_ECHEC = 'L’opération n’a pas abouti.';
const CHAMPS_GARDES = ['instructions', 'lettre'];

// Le cadre Turbo de « Postuler ». Turbo remplace son contenu à chaque réponse ; le cadre, lui, reste : il garde les
// instructions tapées et la lettre non enregistrée, montre l'attente et l'échec, et interdit de changer de CV pendant
// que l'IA rédige.
export default class extends Controller {
    initialize() {
        this.saisies = new Map();
    }

    // Premier chargement, ou formulaire de choix : le cadre vide le dit, le cadre rempli garde son contenu.
    attendre() {
        this.focusAvant = this.element.contains(document.activeElement) ? document.activeElement.id : null;
        this.element.querySelector('[data-postuler-echec]')?.remove();
        if (this.element.firstElementChild) return;
        this.element.replaceChildren(this.paragraphe(TEXTE_ATTENTE, 'doux', 'status'));
    }

    afficher() {
        this.restaurerSaisies();
        const messages = this.element.querySelector('[data-postuler-messages]');
        const libre = this.element.contains(document.activeElement) || document.activeElement === document.body;
        if (messages && libre && !this.element.hidden) messages.focus();
        else if (this.focusAvant && libre) document.getElementById(this.focusAvant)?.focus({ preventScroll: true });
    }

    // Réponse sans le cadre (erreur 500, session perdue) ou réseau coupé : ce qui est déjà saisi reste en place.
    echouer(event) {
        event.preventDefault();
        if (!this.element.querySelector('.postuler')) this.element.replaceChildren();
        this.element.querySelector('[data-postuler-echec]')?.remove();
        const bloc = document.createElement('div');
        bloc.className = 'pile';
        bloc.dataset.postulerEchec = '';
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.className = 'bouton secondaire';
        bouton.textContent = 'Réessayer';
        bouton.addEventListener('click', () => this.reessayer());
        bloc.append(this.paragraphe(TEXTE_ECHEC, 'bandeau alerte', 'alert'), bouton);
        this.element.prepend(bloc);
    }

    reessayer() {
        this.element.querySelector('[data-postuler-echec]')?.remove();
        this.attendre();
        // La page complète n'a pas encore d'adresse de cadre : c'est la sienne.
        if (this.element.src) this.element.reload();
        else this.element.src = window.location.href;
    }

    // Le texte tapé, avec le CV de base affiché ; une lettre revenue au texte enregistré n'est plus à garder.
    retenir(event) {
        const champ = event.target;
        if (!CHAMPS_GARDES.includes(champ.name)) return;
        if (champ.name === 'lettre' && champ.value === champ.defaultValue) this.saisies.delete('lettre');
        else this.saisies.set(champ.name, { texte: champ.value, metier: champ.form.elements.metier?.value });
        if (champ.name === 'instructions') this.compter(champ);
    }

    restaurerSaisies() {
        this.oublierLettreDunAutreCv();
        this.saisies.forEach(({ texte }, nom) => {
            const champ = this.champ(nom);
            if (!champ || champ.readOnly) return;
            champ.value = texte;
            if (nom === 'instructions') this.compter(champ);
        });
    }

    oublierLettreDunAutreCv() {
        const affiche = this.element.querySelector('[data-postuler-generation] input[name="metier"]')?.value;
        if (affiche && affiche !== this.saisies.get('lettre')?.metier) this.saisies.delete('lettre');
    }

    // « confirmation:verifier » : un texte tapé et non enregistré exige la confirmation avant de refaire la lettre.
    verifierLettre(event) {
        const champ = this.champ('lettre');
        if (this.saisies.has('lettre') || (champ && champ.value !== champ.defaultValue)) event.preventDefault();
    }

    champ(nom) {
        return this.element.querySelector(`textarea[name="${nom}"]`);
    }

    compter(champ) {
        const compteur = this.element.querySelector('[data-postuler-compteur]');
        if (compteur) compteur.textContent = `${champ.value.length} / ${champ.maxLength}`;
    }

    // Une rédaction en cours (action longue avec un libellé) : les autres blocs du cadre deviennent inertes.
    verrouiller(event) {
        if (!event.target.dataset.actionLongueLibelleValue) return;
        this.element.querySelectorAll('[data-postuler-verrou]').forEach((bloc) => {
            bloc.inert = !bloc.contains(event.target);
        });
    }

    // Fin d'un envoi. Lettre enregistrée ou refaite avec succès : le texte gardé est périmé. Un échec ne perd rien.
    liberer(event) {
        const { success, formSubmission: { formElement, submitter } } = event.detail;
        const remplacee = formElement.elements.lettre || (submitter?.name === 'partie' && submitter.value === 'lettre');
        if (success && remplacee) this.saisies.delete('lettre');
        this.element.querySelectorAll('[data-postuler-verrou]').forEach((bloc) => { bloc.inert = false; });
    }

    paragraphe(texte, classe, role) {
        const p = document.createElement('p');
        p.className = classe;
        p.setAttribute('role', role);
        p.textContent = texte;
        return p;
    }
}
