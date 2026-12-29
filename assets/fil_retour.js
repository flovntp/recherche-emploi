// Chevron de retour de la barre d'écran : ramène à l'écran précédent par l'historique du navigateur, donc à la même
// place dans la page. Le menu, « Plus » compris, repart de zéro (pas de chevron). Sans écran précédent (lien d'une
// notification), le chevron garde le lien vers l'écran parent écrit par le serveur, s'il y en a un.
//
// La pile suit l'historique de Turbo : une entrée par position, { cle, titre, chemin, terminee }. « chemin » liste les
// positions des écrans précédents, du plus ancien au plus récent.
const STOCKAGE = 'fil-retour';

// Une liste filtrée reste le même écran ; les offres de deux recherches sont deux écrans.
export function cleEcran(adresse) {
    const { pathname, searchParams } = new URL(adresse);
    const recherche = searchParams.get('recherche');

    return recherche ? `${pathname}?recherche=${recherche}` : pathname;
}

function cheminDepuis(pile, position, cle) {
    const precedente = pile[position - 1];
    if (!precedente) return [];
    // Un formulaire envoyé (« Modifier la recherche » enregistré) n'est plus une étape où revenir.
    const etapes = precedente.terminee || precedente.cle === cle ? precedente.chemin : [...precedente.chemin, position - 1];
    // Revenir par un lien à un écran déjà traversé remonte jusqu'à lui, au lieu de tourner en rond.
    const deja = etapes.findIndex((etape) => pile[etape]?.cle === cle);

    return deja === -1 ? etapes : etapes.slice(0, deja);
}

export function arriver(pile, position, { cle, titre }, racine) {
    const connue = pile[position]?.cle === cle ? pile[position].chemin : null;
    const chemin = racine ? [] : connue ?? cheminDepuis(pile, position, cle);

    // Après un chargement complet, des positions peuvent manquer : elles restent vides, pour ne pas décaler les suivantes.
    const avant = Array.from({ length: position }, (_, i) => pile[i] ?? null);

    return [...avant, { cle, titre, chemin, terminee: false }];
}

function lire() {
    try {
        return JSON.parse(sessionStorage.getItem(STOCKAGE)) ?? [];
    } catch {
        return [];
    }
}

function ecrire(pile) {
    try {
        sessionStorage.setItem(STOCKAGE, JSON.stringify(pile));
    } catch {
        // Stockage refusé (navigation privée) : le chevron garde le lien vers l'écran parent.
    }
}

const positionActuelle = () => history.state?.turbo?.restorationIndex ?? 0;

function afficher(pile, position) {
    const lien = document.querySelector('[data-retour]');
    if (!lien) return;
    const cible = pile[position].chemin.at(-1);
    const precedent = pile[cible];
    const nom = precedent?.titre ?? lien.dataset.parentNom;
    lien.hidden = !nom;
    if (!nom) return;
    lien.href = precedent?.cle ?? lien.dataset.parentChemin;
    lien.title = `Retour : ${nom}`;
    lien.querySelector('.sr-only').textContent = lien.title;
    if (precedent) lien.dataset.pas = String(cible - position);
    else delete lien.dataset.pas;
}

export function brancherFilRetour() {
    let racine = false;
    let envoi = null;

    const suivre = () => {
        const position = positionActuelle();
        const titre = document.querySelector('.barre .titre')?.textContent.trim() ?? '';
        const pile = arriver(lire(), position, { cle: cleEcran(window.location.href), titre }, racine);
        racine = false;
        ecrire(pile);
        afficher(pile, position);
    };

    document.addEventListener('turbo:render', suivre);
    document.addEventListener('turbo:load', suivre);
    document.addEventListener('click', (event) => {
        const lien = event.target.closest?.('a[href]');
        const nouvelOnglet = event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
        const pas = nouvelOnglet ? undefined : lien?.dataset.pas;
        // Remonter vers l'écran parent repart de zéro, comme un onglet : sinon les deux écrans se renverraient l'un à l'autre.
        racine = !nouvelOnglet && Boolean(lien?.matches('[data-onglet], [data-retour]')) && !pas;
        if (!pas) return;
        event.preventDefault();
        history.go(Number(pas));
    }, true);
    document.addEventListener('turbo:submit-start', ({ target }) => {
        // Envoyé dans un cadre (« Postuler » dans la carte d'une offre) : seul le cadre change, l'écran reste une étape où revenir.
        // De même pour un formulaire qui vise un cadre sans être dedans (« En discuter avec l'IA »).
        const vise = target.dataset.turboFrame;
        const dansUnCadre = Boolean((vise && vise !== '_top') || target.closest('turbo-frame:not([target="_top"])'));
        envoi = dansUnCadre ? null : { position: positionActuelle(), chemin: window.location.pathname };
    });
    document.addEventListener('turbo:submit-end', ({ detail }) => {
        const reponse = detail.fetchResponse;
        if (!envoi || detail.formSubmission.isSafe || !detail.success || !reponse?.redirected || reponse.location.pathname === envoi.chemin) return;
        const pile = lire();
        if (pile[envoi.position]) pile[envoi.position].terminee = true;
        ecrire(pile);
    });
}
