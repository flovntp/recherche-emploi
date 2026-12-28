import { Controller } from '@hotwired/stimulus';

// Panneau de discussion avec l'IA (R36 à R40, R44, R45). Le contenu est un Turbo Frame rechargé par le serveur après chaque action.
// Le texte de l'utilisateur est inséré par textContent ; le texte de l'IA n'est jamais manipulé ici (il arrive rendu et échappé par Twig).
const LARGEUR_BUREAU = 1000;
const TAILLE_CV_MAX = 5 * 1024 * 1024;

export default class extends Controller {
    static targets = ['cadre', 'fil', 'saisie', 'confirmation', 'attente', 'formulaire', 'formulaireCv', 'fichier', 'confirmer'];
    static values = { url: String };

    connect() {
        this.surClic = (ev) => {
            const bouton = ev.target.closest('[data-discussion-ouvrir]');
            if (bouton) {
                ev.preventDefault();
                this.ouvert ? this.fermer() : this.ouvrir();
            }
        };
        this.surTouche = (ev) => ev.key === 'Escape' && this.ouvert && this.echap(ev);
        this.surRendu = () => { this.marquerBoutons(); this.majInertie(); };
        this.surChargement = () => this.apresChargement();
        this.surAvantRendu = (ev) => ev.target === this.cadreTarget && this.garderBrouillon();
        this.surCadreRendu = (ev) => ev.target === this.cadreTarget && this.rendreBrouillon();
        this.surGlisser = (ev) => this.glisser(ev);
        this.surDepot = (ev) => this.deposer(ev);
        document.addEventListener('click', this.surClic);
        document.addEventListener('keydown', this.surTouche);
        document.addEventListener('turbo:render', this.surRendu);
        window.addEventListener('resize', this.surRendu);
        this.element.addEventListener('turbo:frame-load', this.surChargement);
        this.element.addEventListener('turbo:before-frame-render', this.surAvantRendu);
        this.element.addEventListener('turbo:frame-render', this.surCadreRendu);
        this.element.addEventListener('dragover', this.surGlisser);
        this.element.addEventListener('dragleave', this.surGlisser);
        this.element.addEventListener('drop', this.surDepot);
    }

    disconnect() {
        document.removeEventListener('click', this.surClic);
        document.removeEventListener('keydown', this.surTouche);
        document.removeEventListener('turbo:render', this.surRendu);
        window.removeEventListener('resize', this.surRendu);
        this.element.removeEventListener('turbo:frame-load', this.surChargement);
        this.element.removeEventListener('turbo:before-frame-render', this.surAvantRendu);
        this.element.removeEventListener('turbo:frame-render', this.surCadreRendu);
        this.element.removeEventListener('dragover', this.surGlisser);
        this.element.removeEventListener('dragleave', this.surGlisser);
        this.element.removeEventListener('drop', this.surDepot);
    }

    get ouvert() {
        return !this.element.hidden;
    }

    get boutons() {
        return document.querySelectorAll('[data-discussion-ouvrir]');
    }

    // Ouverture : le focus entre dans la saisie (R37) ; le contenu est chargé à la première ouverture, rechargé ensuite.
    ouvrir() {
        this.element.hidden = false;
        document.documentElement.dataset.discussion = 'ouverte';
        this.marquerBoutons();
        this.majInertie();
        if (this.cadreTarget.src) {
            this.cadreTarget.reload();
        } else {
            this.cadreTarget.src = this.urlValue;
        }
        if (this.hasSaisieTarget) this.saisieTarget.focus();
    }

    // Fermeture (Retour, Fermer, Échap, ou « Discuter » à nouveau) : le focus revient au bouton « Discuter » (R37).
    fermer() {
        this.element.hidden = true;
        delete document.documentElement.dataset.discussion;
        this.marquerBoutons();
        this.majInertie();
        this.boutons[0]?.focus();
    }

    echap(ev) {
        ev.preventDefault();
        if (this.hasConfirmationTarget && !this.confirmationTarget.hidden) {
            this.garderHistorique();
        } else {
            this.fermer();
        }
    }

    marquerBoutons() {
        this.boutons.forEach((bouton) => bouton.setAttribute('aria-expanded', String(this.ouvert)));
    }

    // En plein écran (sous 1000 px), l'écran derrière est inerte : le Tab reste dans le panneau.
    majInertie() {
        const inerte = this.ouvert && window.innerWidth < LARGEUR_BUREAU;
        document.querySelectorAll('.principal, .nav').forEach((zone) => { zone.inert = inerte; });
    }

    apresChargement() {
        if (this.hasFilTarget) this.filTarget.scrollTop = this.filTarget.scrollHeight;
        if (this.ouvert && this.hasSaisieTarget && !this.element.contains(document.activeElement)) this.saisieTarget.focus();
    }

    // Une réponse ou une carte qui arrive remplace tout le panneau : le message en cours de frappe et le curseur sont gardés.
    garderBrouillon() {
        this.brouillon = null;
        if (!this.hasSaisieTarget || '' === this.saisieTarget.value) return;
        const { value, selectionStart, selectionEnd } = this.saisieTarget;
        this.brouillon = { value, selectionStart, selectionEnd, actif: document.activeElement === this.saisieTarget };
    }

    rendreBrouillon() {
        if (!this.brouillon || !this.hasSaisieTarget) return;
        const { value, selectionStart, selectionEnd, actif } = this.brouillon;
        this.brouillon = null;
        this.saisieTarget.value = value;
        this.saisieTarget.setSelectionRange(selectionStart, selectionEnd);
        this.ajuster();
        if (actif) this.saisieTarget.focus();
    }

    // Saisie : Entrée envoie, Maj+Entrée ajoute une ligne (R38).
    touche(ev) {
        if (ev.target === this.saisieTarget && ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) {
            ev.preventDefault();
            this.formulaireTarget.requestSubmit();
        }
    }

    exemple(ev) {
        this.saisieTarget.value = ev.currentTarget.dataset.texte;
        this.ajuster();
        this.saisieTarget.focus();
    }

    // Saisie qui grandit avec le texte : de 2 à 6 lignes, puis défilement.
    ajuster() {
        const champ = this.saisieTarget;
        champ.style.height = 'auto';
        champ.style.height = `${Math.min(champ.scrollHeight, 168)}px`;
    }

    verifier(ev) {
        if ('' === this.saisieTarget.value.trim()) ev.preventDefault();
    }

    // Attente : « <Fournisseur> réfléchit… » annoncé dans la bande role="status" ; le bouton est désactivé par Turbo (R39).
    // Le champ est vidé dès l'envoi (Turbo a déjà lu le formulaire) ; il est rendu si l'envoi échoue.
    debutEnvoi() {
        this.envoye = this.saisieTarget.value;
        this.ajouterBulle(this.envoye.trim());
        this.saisieTarget.value = '';
        this.ajuster();
        this.annoncer(this.attenteTarget.dataset.texte);
    }

    debutCv() {
        this.ajouterBulle('CV en cours d\'envoi…');
        this.annoncer('J\'analyse votre CV…');
    }

    finEnvoi(ev) {
        this.annoncer('');
        if (this.envoye && false === ev?.detail?.success && this.hasSaisieTarget && '' === this.saisieTarget.value) {
            this.saisieTarget.value = this.envoye;
            this.ajuster();
        }
        this.envoye = null;
    }

    annoncer(texte) {
        if (this.hasAttenteTarget) this.attenteTarget.textContent = texte;
    }

    ajouterBulle(texte) {
        const bulle = document.createElement('div');
        bulle.className = 'bulle moi';
        const auteur = document.createElement('span');
        auteur.className = 'petit';
        auteur.textContent = 'Vous';
        bulle.append(auteur, document.createTextNode(texte));
        this.filTarget.append(bulle);
        this.filTarget.scrollTop = this.filTarget.scrollHeight;
    }

    // CV (R44) : PDF de 5 Mo au plus, par le trombone ou en le glissant sur le panneau.
    joindre() {
        const fichier = this.fichierTarget.files[0];
        if (!fichier) return;
        if (fichier.size > TAILLE_CV_MAX) {
            this.fichierTarget.value = '';
            this.annoncer('Ce PDF dépasse 5 Mo.');
            return;
        }
        this.formulaireCvTarget.requestSubmit();
    }

    glisser(ev) {
        if (!ev.dataTransfer || !Array.from(ev.dataTransfer.types).includes('Files')) return;
        ev.preventDefault();
        this.element.classList.toggle('depot', 'dragover' === ev.type);
    }

    deposer(ev) {
        if (!ev.dataTransfer || 0 === ev.dataTransfer.files.length) return;
        ev.preventDefault();
        this.element.classList.remove('depot');
        const fichier = ev.dataTransfer.files[0];
        if ('application/pdf' !== fichier.type) {
            this.annoncer('Déposez un fichier PDF.');
            return;
        }
        this.fichierTarget.files = ev.dataTransfer.files;
        this.joindre();
    }

    // Carte à plusieurs écritures : le bouton annonce le nombre de cases cochées ; aucune case, pas de confirmation (R42).
    compter(ev) {
        const formulaire = ev.target.closest('form');
        const bouton = formulaire.querySelector('[data-discussion-target="confirmer"]');
        const nombre = formulaire.querySelectorAll('input[name="ecritures[]"]:checked').length;
        bouton.textContent = `Confirmer (${nombre})`;
        bouton.disabled = 0 === nombre;
    }

    // « Nouvelle discussion » : confirmation légère en ligne (R45).
    demanderNouvelle() {
        this.confirmationTarget.hidden = false;
        this.confirmationTarget.querySelector('button[type="button"]').focus();
    }

    garderHistorique() {
        this.confirmationTarget.hidden = true;
        this.element.querySelector('[aria-controls="disc-confirmation"]')?.focus();
    }
}
