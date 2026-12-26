// Outils communs de l'action longue (R48). Les icônes sont déjà rendues par Twig (modèle caché de base.html.twig) :
// le navigateur n'en dessine aucune lui-même.
export const EVENEMENT_DEBUT = 'debut';
export const EVENEMENT_FIN = 'fin';
export const PREFIXE_EVENEMENT = 'action-longue';

export function cloner(nom) {
    const modele = document.querySelector('#actions-en-cours template[data-role="icones"]');
    if (!modele) return null;
    const source = Array.from(modele.content.children).find((el) => el.dataset.nom === nom);
    const svg = source ? source.querySelector('svg') : null;
    return svg ? svg.cloneNode(true) : null;
}

// « 0:42 », « 12:05 » : le temps écoulé.
export function formaterDuree(millisecondes) {
    const secondes = Math.max(0, Math.floor(millisecondes / 1000));
    return `${Math.floor(secondes / 60)}:${String(secondes % 60).padStart(2, '0')}`;
}
