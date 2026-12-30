import { Controller } from '@hotwired/stimulus';

// Télécharger et partager un PDF sans jamais l'ouvrir (l'appli installée n'a pas de bouton retour). Télécharger : fenêtre
// « Enregistrer sous » si le navigateur l'a, sinon sur un appareil tactile la feuille de partage (iOS : « Enregistrer dans
// Fichiers »), sinon le lien ordinaire. Sans JavaScript, le lien télécharge.
const TYPE_PDF = 'application/pdf';
const DELAI_REVOCATION = 60000; // le temps que le navigateur lise le blob
const PRET = 'Le fichier est prêt : touchez encore le bouton.';
const ECHEC = "Le fichier n'a pas pu être chargé. Réessayez.";

export default class extends Controller {
    static targets = ['partage', 'message'];
    static values = { url: String, nom: String };

    connect() {
        if (this.hasPartageTarget) {
            this.partageTarget.hidden = !this.partagePossible();
        }
    }

    telecharger(event) {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        // Choisi avant de bloquer le lien : sans fenêtre ni partage, on laisse faire le navigateur.
        const tactile = window.matchMedia('(pointer: coarse)').matches;
        let geste = tactile && this.partagePossible() ? this.envoyer : null;
        if (window.showSaveFilePicker) {
            geste = this.enregistrer;
        }
        if (geste) {
            event.preventDefault();
            this.agir(event.currentTarget, geste);
        }
    }

    partager(event) {
        this.agir(event.currentTarget, this.envoyer);
    }

    partagePossible() {
        const essai = new File(['%PDF'], 'essai.pdf', { type: TYPE_PDF });
        return Boolean(navigator.canShare?.({ files: [essai] }));
    }

    async agir(bouton, geste) {
        if (this.enCours) {
            return;
        }
        this.enCours = true;
        bouton.setAttribute('aria-busy', 'true');
        this.messageTarget.textContent = '';
        try {
            this.fichier ??= await this.charger();
            await this.remettre(geste);
        } catch {
            this.messageTarget.textContent = ECHEC;
        } finally {
            this.enCours = false;
            bouton.removeAttribute('aria-busy');
        }
    }

    async charger() {
        const reponse = await fetch(this.urlValue, { credentials: 'same-origin' });
        if (!reponse.ok || !reponse.headers.get('Content-Type')?.startsWith(TYPE_PDF)) {
            throw new Error(ECHEC);
        }
        return new File([await reponse.blob()], this.nomValue, { type: TYPE_PDF });
    }

    // Le fichier n'est gardé que si le geste a expiré pendant le chargement : l'appui suivant part sans recharger.
    async remettre(geste) {
        try {
            await geste.call(this, this.fichier);
        } catch (erreur) {
            if (this.gesteExpire(erreur)) {
                this.messageTarget.textContent = PRET;
                return;
            }
            if ('AbortError' !== erreur.name) {
                this.telechargerBlob(this.fichier);
            }
        }
        this.fichier = null;
    }

    // Le partage dit « NotAllowedError » ; la fenêtre d'enregistrement, elle, dit « SecurityError ».
    gesteExpire(erreur) {
        return 'NotAllowedError' === erreur.name || ('SecurityError' === erreur.name && false === navigator.userActivation?.isActive);
    }

    envoyer(fichier) {
        return navigator.share({ files: [fichier] });
    }

    async enregistrer(fichier) {
        const choix = await window.showSaveFilePicker({ suggestedName: this.nomValue, types: [{ description: 'PDF', accept: { [TYPE_PDF]: ['.pdf'] } }] });
        const flux = await choix.createWritable();
        await flux.write(fichier);
        await flux.close();
    }

    telechargerBlob(fichier) {
        const lien = document.createElement('a');
        lien.href = URL.createObjectURL(fichier);
        lien.download = this.nomValue;
        document.body.append(lien);
        lien.click();
        lien.remove();
        setTimeout(() => URL.revokeObjectURL(lien.href), DELAI_REVOCATION);
    }
}
