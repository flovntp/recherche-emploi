import { Controller } from '@hotwired/stimulus';

// Confirmation dans la page (R51, R55), jamais confirm() : le bouton déclencheur fait place à une boîte
// « Confirmer / Garder ». Le focus va sur « Garder » à l'ouverture et revient au déclencheur ; Échap annule.
export default class extends Controller {
    // « champ » (facultatif) : champs cachés envoyés seulement quand la boîte est ouverte.
    static targets = ['action', 'boite', 'premier', 'champ'];

    static values = { requise: Boolean };

    ouvrir() {
        this.basculer(true);
        this.premierTarget.focus();
    }

    // Sur un bouton d'envoi : ne confirme que si c'est requis, ou si un écouteur de « confirmation:verifier » annule l'événement.
    demander(event) {
        if (!this.requiseValue && !this.dispatch('verifier', { cancelable: true }).defaultPrevented) return;
        event.preventDefault();
        this.ouvrir();
    }

    annuler() {
        this.refermer();
        this.actionTarget.querySelector('button')?.focus();
    }

    // Sans déplacer le focus : un autre bouton d'envoi du même formulaire part sans rien confirmer.
    refermer() {
        this.basculer(false);
    }

    basculer(ouverte) {
        this.actionTarget.hidden = ouverte;
        this.boiteTarget.hidden = !ouverte;
        this.champTargets.forEach((champ) => { champ.disabled = !ouverte; });
    }

    // Pendant un envoi, « Garder » est désactivé : la boîte reste.
    echap(event) {
        if (!this.boiteTarget.hidden && !this.premierTarget.disabled) {
            event.stopPropagation();
            this.annuler();
        }
    }
}
