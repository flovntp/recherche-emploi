import { Controller } from '@hotwired/stimulus';

const EN_TETE_JETON = 'X-CSRF-Token';
const ECHEC_ESSAI = 'L’envoi de l’essai a échoué. Réessayez dans un instant.';

// Notifications push de l'appareil (R50) : quatre états (non activées, activées, refusées, iPhone hors appli installée)
// plus « indisponible » pour un navigateur sans push. La permission n'est demandée qu'au clic sur « Activer ».
export default class extends Controller {
    static targets = ['panneau', 'statut'];
    static values = { cleUrl: String, creerClesUrl: String, abonnerUrl: String, essaiUrl: String, serviceWorker: String };

    async connect() {
        this.cle = null;
        const etat = this.etatInitial();
        if (etat !== null) return this.afficher(etat);
        try {
            this.inscription = await navigator.serviceWorker.register(this.serviceWorkerValue);
            await navigator.serviceWorker.ready;
            const abonnement = await this.inscription.pushManager.getSubscription();
            const actif = Notification.permission === 'granted' && abonnement;
            this.afficher(actif ? 'actif' : 'non');
            this.cle = await this.chargerCle();
            // Un abonnement fait avec d'anciennes clés ne reçoit plus rien : il faut réactiver.
            if (actif && this.cle && !this.memeCle(abonnement, this.cle.clePublique)) this.afficher('non');
        } catch (erreur) {
            this.afficher('non');
        }
    }

    /** Un état décidé sans réseau, ou null s'il faut interroger le service worker. */
    etatInitial() {
        if (this.estIphoneHorsAppli()) return 'iphone';
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return 'indisponible';
        return Notification.permission === 'denied' ? 'refus' : null;
    }

    estIphoneHorsAppli() {
        const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const installee = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        return ios && (!installee || !('PushManager' in window));
    }

    afficher(etat) {
        this.panneauTargets.forEach((panneau) => { panneau.hidden = panneau.dataset.etat !== etat; });
    }

    dire(texte) {
        this.statutTarget.textContent = texte;
    }

    async activer() {
        // La demande de permission est faite d'abord, dans le geste de l'utilisateur (exigé par iOS).
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') return this.afficher('refus');
        this.dire('Activation en cours…');
        try {
            // La réponse lue à l'ouverture est réutilisée : moins d'attente entre le geste et l'abonnement.
            this.cle ??= await this.chargerCle();
            if (!this.cle) throw new Error('le serveur ne répond pas');
            this.cle.clePublique ??= await this.creerCles();
            await this.abonner();
            this.afficher('actif');
            this.dire('Notifications activées sur cet appareil.');
        } catch (erreur) {
            this.dire(`L'activation a échoué : ${erreur.message}`);
        }
    }

    /** Premier abonnement : le serveur crée ses clés (sans effet si elles existent). */
    async creerCles() {
        const reponse = await this.appeler('POST', this.creerClesUrlValue);
        return (await this.lireReponse(reponse, 'les notifications ne peuvent pas être préparées')).clePublique;
    }

    async abonner() {
        const ancien = await this.inscription.pushManager.getSubscription();
        if (ancien && !this.memeCle(ancien, this.cle.clePublique)) await this.retirer(ancien);
        const abonnement = await this.inscription.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: this.cleEnOctets(this.cle.clePublique),
        });
        await this.lireReponse(await this.appeler('POST', this.abonnerUrlValue, abonnement.toJSON()), 'abonnement refusé');
    }

    /** Le corps JSON d'une réponse réussie ; sinon une erreur avec le message du serveur, ou celui par défaut. */
    async lireReponse(reponse, parDefaut) {
        const donnees = await reponse.json().catch(() => ({}));
        if (!reponse.ok) throw new Error(donnees.erreur ?? parDefaut);
        return donnees;
    }

    /** L'abonnement a-t-il été fait avec cette clé publique ? */
    memeCle(abonnement, clePublique) {
        const actuelle = abonnement.options?.applicationServerKey;
        if (!clePublique || !actuelle) return false;
        const attendue = this.cleEnOctets(clePublique);
        const octets = new Uint8Array(actuelle);
        return octets.length === attendue.length && octets.every((octet, i) => octet === attendue[i]);
    }

    async retirer(abonnement) {
        await this.appeler('DELETE', this.abonnerUrlValue, { endpoint: abonnement.endpoint });
        await abonnement.unsubscribe();
    }

    async essai() {
        this.dire('Envoi en cours…');
        try {
            const abonnement = await this.inscription.pushManager.getSubscription();
            const corps = { endpoint: abonnement?.endpoint ?? null };
            const reponse = await this.appeler('POST', this.essaiUrlValue, corps);
            const donnees = await reponse.json().catch(() => ({}));
            // Le serveur ne connaît plus cet appareil (409 : aucun abonné).
            if (reponse.status === 409 || donnees.appareilAbonne === false) await this.oublier(abonnement);
            this.dire((reponse.ok ? donnees.message : donnees.erreur) ?? ECHEC_ESSAI);
        } catch (erreur) {
            this.dire(ECHEC_ESSAI);
        }
    }

    /** Abandonne l'abonnement local mort : la réactivation créera un nouvel endpoint. */
    async oublier(abonnement) {
        this.afficher('non');
        await abonnement?.unsubscribe().catch(() => {});
    }

    async desactiver() {
        const abonnement = await this.inscription.pushManager.getSubscription();
        if (abonnement) await this.retirer(abonnement);
        this.afficher('non');
        this.dire('Notifications désactivées sur cet appareil.');
    }

    /** { clePublique, jeton } (clePublique nulle tant que les clés n'existent pas), ou null si l'appel échoue. */
    async chargerCle() {
        const reponse = await fetch(this.cleUrlValue, { headers: { Accept: 'application/json' } });
        return reponse.ok ? reponse.json() : null;
    }

    async appeler(methode, url, corps = null) {
        this.cle ??= await this.chargerCle();
        const entetes = { Accept: 'application/json', [EN_TETE_JETON]: this.cle?.jeton ?? '' };
        if (corps) entetes['Content-Type'] = 'application/json';
        return fetch(url, { method: methode, headers: entetes, body: corps ? JSON.stringify(corps) : undefined });
    }

    cleEnOctets(base64Url) {
        const base64 = (base64Url + '='.repeat((4 - (base64Url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(base64), (caractere) => caractere.charCodeAt(0));
    }
}
