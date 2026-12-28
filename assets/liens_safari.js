// Appli installée sur iPhone : un lien externe s'y ouvre dans une fenêtre intégrée à l'appli. Le préfixe « x-safari- »
// l'ouvre dans Safari. Il n'est pas documenté par Apple et ne marche qu'à partir d'iOS 17 : partout ailleurs, le lien
// garde son comportement normal (nouvel onglet).
const IOS_MINIMUM = 17;

export function ouvreDansSafari({ standalone, userAgent }) {
    const version = /iPhone OS (\d+)_/.exec(userAgent);

    return standalone === true && version !== null && Number(version[1]) >= IOS_MINIMUM;
}

export function brancherLiensSafari() {
    if (!ouvreDansSafari(navigator)) return;
    document.addEventListener('click', (event) => {
        const lien = event.target.closest?.('a[target="_blank"][href^="https://"]');
        if (!lien || event.defaultPrevented) return;
        event.preventDefault();
        window.location.href = `x-safari-${lien.href}`;
    });
}
