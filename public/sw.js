/*
 * Service worker de VNTP Emploi, portée « / » : il ne gère que les notifications push (pas de cache hors ligne).
 * Message reçu (JSON) : { titre, corps, url, icone, badge, tag } — voir App\Notification\MessagePush.
 */
const ICONE = '/icones/icone-192.png';
const RACINE = self.location.origin + '/';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// Une adresse d'une autre origine n'est jamais ouverte : on retombe sur l'accueil.
function adresseSure(url) {
  try {
    const adresse = new URL(url, self.location.origin);
    return adresse.origin === self.location.origin ? adresse.href : RACINE;
  } catch (e) {
    return RACINE;
  }
}

function lireMessage(donnees) {
  if (!donnees) {
    return {};
  }
  try {
    return donnees.json();
  } catch (e) {
    return { corps: donnees.text() };
  }
}

self.addEventListener('push', (event) => {
  const message = lireMessage(event.data);
  const options = {
    body: message.corps || '',
    icon: message.icone || ICONE,
    badge: message.badge || ICONE,
    data: { url: adresseSure(message.url || '/') },
  };
  if (message.tag) {
    options.tag = message.tag; // une seule notification par recherche : la nouvelle remplace l'ancienne
    options.renotify = true;
  }
  event.waitUntil(self.registration.showNotification(message.titre || 'VNTP Emploi', options));
});

// Un clic ouvre l'adresse de la recherche, ou fait passer au premier plan la fenêtre déjà ouverte de l'appli.
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const cible = adresseSure(event.notification.data && event.notification.data.url);
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (fenetres) => {
      const ouverte = fenetres.find((f) => new URL(f.url).origin === self.location.origin);
      if (!ouverte) {
        return self.clients.openWindow(cible);
      }
      try {
        const naviguee = ouverte.url === cible ? ouverte : await ouverte.navigate(cible);
        return (naviguee || ouverte).focus();
      } catch (e) {
        return self.clients.openWindow(cible);
      }
    }),
  );
});
