import { Controller } from '@hotwired/stimulus';
import Brouillons from '../discussion_brouillons.js';

// Panneau de discussion avec l'IA (R36 à R40, R44, R45). Le contenu est un Turbo Frame rechargé par le serveur après chaque action.
// Le texte de l'utilisateur est inséré par textContent ; le texte de l'IA n'est jamais manipulé ici (il arrive rendu et échappé par Twig).
const LARGEUR_BUREAU = 1000;
const TAILLE_CV_MAX = 5 * 1024 * 1024;

export default class extends Controller {
    static targets = ['cadre', 'fil', 'saisie', 'retour', 'attente', 'formulaire', 'formulaireCv', 'fichier', 'confirmer'];
    static values = { url: String };

    connect() {
        this.brouillons = new Brouillons();
        this.surClic = (ev) => this.cliquer(ev);
        this.surEnvoiContexte = (ev) => this.poserContexte(ev);
        this.surEnvoi = (ev) => this.suivreEnvoi(ev);
        this.surCadreCharge = () => this.marquerOccupation();
        this.surTouche = (ev) => ev.key === 'Escape' && this.ouvert && this.echap(ev);
        this.surRendu = () => { this.oublierEcran(); this.marquerBoutons(); this.marquerOccupation(); this.majInertie(); };
        // Turbo déplace le panneau d'une page à l'autre, ce qui remet le fil tout en haut : sa position est rendue.
        this.surAvantPage = () => { this.defilement = this.ouvert && this.hasFilTarget ? this.filTarget.scrollTop : null; };
        this.surPage = () => { if (null !== this.defilement && this.hasFilTarget) this.filTarget.scrollTop = this.defilement; };
        this.surChargement = () => this.apresChargement();
        this.surAvantRendu = (ev) => ev.target === this.cadreTarget && this.garderBrouillon();
        this.surCadreRendu = (ev) => ev.target === this.cadreTarget && this.rendreBrouillon();
        this.surGlisser = (ev) => this.glisser(ev);
        this.surDepot = (ev) => this.deposer(ev);
        document.addEventListener('click', this.surClic);
        document.addEventListener('keydown', this.surTouche);
        document.addEventListener('turbo:before-render', this.surAvantPage);
        document.addEventListener('turbo:render', this.surPage);
        document.addEventListener('turbo:render', this.surRendu);
        window.addEventListener('resize', this.surRendu);
        this.element.addEventListener('turbo:frame-load', this.surChargement);
        this.element.addEventListener('turbo:before-frame-render', this.surAvantRendu);
        this.element.addEventListener('turbo:frame-render', this.surCadreRendu);
        this.element.addEventListener('dragover', this.surGlisser);
        this.element.addEventListener('dragleave', this.surGlisser);
        this.element.addEventListener('drop', this.surDepot);
        // En capture : « En discuter avec l'IA » est intercepté avant que le cadre Turbo qui le contient ne le prenne.
        document.addEventListener('submit', this.surEnvoiContexte, true);
        document.addEventListener('turbo:frame-load', this.surCadreCharge);
        this.element.addEventListener('turbo:submit-start', this.surEnvoi);
    }

    disconnect() {
        document.removeEventListener('submit', this.surEnvoiContexte, true);
        document.removeEventListener('turbo:frame-load', this.surCadreCharge);
        this.element.removeEventListener('turbo:submit-start', this.surEnvoi);
        document.removeEventListener('click', this.surClic);
        document.removeEventListener('keydown', this.surTouche);
        document.removeEventListener('turbo:before-render', this.surAvantPage);
        document.removeEventListener('turbo:render', this.surPage);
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

    // Le formulaire caché de la page affichée, qui porte son sujet (absent si elle n'en a pas).
    get formulairePage() {
        return document.querySelector('body > form[data-discussion-page]');
    }

    get sujetPage() {
        return this.formulairePage?.elements.sujet.value;
    }

    // « Discuter » d'une carte : parle de son offre. « Discuter » de la barre : ferme, ou ouvre sur le sujet de la page.
    cliquer(ev) {
        if (this.suivreLien(ev)) return;
        const carte = ev.target.closest('[data-discussion-sujet]');
        const barre = ev.target.closest('[data-discussion-ouvrir]');
        if (!carte && !barre) return;
        ev.preventDefault();
        if (carte) this.ouvrirSur(carte, carte.dataset.discussionSujet);
        else if (this.ouvert) this.fermer();
        else if (this.sujetPage === this.ecranPose) this.ouvrir({ origine: barre });
        else this.ouvrirSur(barre, this.sujetPage);
    }

    // Un lien du panneau change la page derrière : en plein écran, le panneau se ferme pour la montrer.
    suivreLien(ev) {
        const lien = ev.target.closest('a[data-turbo-frame="_top"]');
        if (!lien || !this.element.contains(lien)) return false;
        if (window.innerWidth < LARGEUR_BUREAU && !ev.metaKey && !ev.ctrlKey) this.fermer();
        return true;
    }

    // Sur le même écran, rouvrir le panneau garde la conversation et le sujet choisis (ou retiré) ; un autre écran les oublie.
    oublierEcran() {
        if (this.sujetPage !== this.ecranPose) this.ecranPose = null;
    }

    // Sans sujet à transmettre, le panneau s'ouvre simplement.
    ouvrirSur(origine, sujet) {
        const formulaire = this.formulairePage;
        if (formulaire && sujet) this.ouvrirEtEnvoyer(formulaire, origine, sujet);
        else this.ouvrir({ origine });
    }

    // Ouverture : le focus entre dans la saisie (R37) ; le contenu est chargé à la première ouverture, rechargé ensuite,
    // sauf si un envoi apporte déjà le sien (charger: false) ou est encore en cours.
    ouvrir({ charger = true, origine = null } = {}) {
        if (!this.ouvert) this.origine = origine;
        this.element.hidden = false;
        document.documentElement.dataset.discussion = 'ouverte';
        this.marquerBoutons();
        this.majInertie();
        this.allerALaFin();
        if (charger && !this.occupe) this.chargerCadre();
        if (this.hasSaisieTarget) this.saisieTarget.focus();
    }

    // Le cadre repart toujours de la discussion, même s'il affichait l'historique (Turbo change alors son adresse).
    chargerCadre() {
        const adresse = new URL(this.urlValue, document.baseURI).href;
        const { src } = this.cadreTarget;
        if (src && new URL(src, document.baseURI).href === adresse) {
            this.cadreTarget.reload();
        } else {
            this.cadreTarget.src = adresse;
        }
    }

    // Fermeture (Retour, Fermer, Échap, ou « Discuter » à nouveau) : le focus revient au bouton qui a ouvert, sinon à « Discuter » (R37).
    fermer() {
        this.element.hidden = true;
        delete document.documentElement.dataset.discussion;
        this.marquerBoutons();
        this.majInertie();
        const { origine } = this;
        const visible = origine?.isConnected && !origine.disabled && origine.getClientRects().length > 0;
        (visible ? origine : this.boutons[0])?.focus();
    }

    // « En discuter avec l'IA » : intercepté, pour que ni l'attente, ni l'échec, ni le verrou du cadre « Postuler » ne s'en mêlent.
    poserContexte(ev) {
        const formulaire = ev.target.closest('form[data-discussion-contexte]');
        if (!formulaire || this.element.contains(formulaire)) return;
        ev.preventDefault();
        ev.stopPropagation();
        this.ouvrirEtEnvoyer(formulaire, ev.submitter);
    }

    // Le panneau s'ouvre ou reste ouvert, et une copie du formulaire (le relais) part depuis le panneau, avec le sujet donné
    // à la place du sien. Si un envoi court déjà, rien n'est posé : le panneau s'ouvre seulement.
    ouvrirEtEnvoyer(formulaire, origine, sujet = null) {
        this.ouvrir({ charger: false, origine });
        if (this.occupe) return;
        this.occuper(true);
        const relais = formulaire.cloneNode(true);
        relais.hidden = true;
        if (sujet) relais.elements.sujet.value = sujet;
        const ecran = this.sujetPage;
        relais.addEventListener('turbo:submit-end', (fin) => this.finContexte(fin, relais, ecran), { once: true });
        this.element.append(relais);
        relais.requestSubmit();
    }

    finContexte(ev, relais, ecran) {
        relais.remove();
        if (ev.detail.success) {
            this.ecranPose = ecran;
            return;
        }
        if (this.hasSaisieTarget) this.annoncer('Le sujet n’a pas pu être ajouté à la discussion. Réessayez.');
        else this.chargerCadre();
    }

    // Tant qu'un envoi court (l'IA peut mettre 2 minutes), poser ou retirer le contexte, ou changer de conversation, ferait perdre
    // la réponse affichée ensuite. L'écoute est posée sur le formulaire lui-même : elle entend la fin même s'il a déjà quitté la page.
    // Après un choix de conversation réussi, rouvrir le panneau sur le même écran la garde.
    suivreEnvoi(ev) {
        this.occuper(true);
        this.brouillons.oublierRefus();
        const choix = ev.target.matches('[data-discussion-choix]');
        const ecran = this.sujetPage;
        ev.target.addEventListener('turbo:submit-end', (fin) => {
            this.occuper(false);
            if (choix && fin.detail.success) this.ecranPose = ecran;
        }, { once: true });
    }

    occuper(occupe) {
        this.occupe = occupe;
        this.marquerOccupation();
    }

    marquerOccupation() {
        document.querySelectorAll('[data-discussion-pose], [data-discussion-retirer], [data-discussion-verrou]')
            .forEach((bouton) => { bouton.disabled = Boolean(this.occupe); });
    }

    echap(ev) {
        ev.preventDefault();
        this.fermer();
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
        this.marquerOccupation();
        this.allerALaFin();
        if (!this.ouvert || this.element.contains(document.activeElement)) return;
        // L'historique reçoit le focus sur son retour, la discussion dans la saisie.
        if (this.hasRetourTarget) this.retourTarget.focus();
        else if (this.hasSaisieTarget) this.saisieTarget.focus();
    }

    allerALaFin() {
        if (this.hasFilTarget) this.filTarget.scrollTop = this.filTarget.scrollHeight;
    }

    // La conversation affichée, portée par le formulaire de saisie (absent de l'historique).
    get conversation() {
        return this.hasFormulaireTarget ? this.formulaireTarget.dataset.conversation : null;
    }

    // Une réponse ou une carte qui arrive remplace tout le panneau : le message en cours de frappe et le curseur sont gardés.
    garderBrouillon() {
        this.brouillons.garder(this.hasSaisieTarget ? this.saisieTarget : null, this.conversation);
    }

    rendreBrouillon() {
        if (!this.hasSaisieTarget) return;
        const brouillon = this.brouillons.reprendre(this.conversation);
        if (!brouillon) return;
        const { value, selectionStart, selectionEnd, actif } = brouillon;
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
        if (false === ev?.detail?.success) this.brouillons.refus = true;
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
        this.allerALaFin();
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
}
