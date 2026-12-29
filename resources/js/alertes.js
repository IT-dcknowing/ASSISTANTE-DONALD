/**
 * Alertes reçues application fermée. Dans l'application Android, le pont
 * « DonaldMobile » confie à l'application un jeton qui ne sait que relever les
 * alertes ; dans un navigateur, on s'abonne aux notifications web.
 */

const entetes = () => ({
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
});

async function envoyer(url, donnees) {
    const reponse = await fetch(url, { method: 'POST', headers: entetes(), credentials: 'same-origin', body: JSON.stringify(donnees) });
    if (!reponse.ok) throw new Error(`Refus du serveur (${reponse.status})`);
    return reponse.json();
}

function octets(cle) {
    const base = atob(cle.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(cle.length / 4) * 4, '='));
    return Uint8Array.from(base, (c) => c.charCodeAt(0));
}

const texteUrl = (tampon) => btoa(String.fromCharCode(...new Uint8Array(tampon))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

function nomAppareil() {
    const agent = navigator.userAgent;
    const systeme = [['iPhone', 'iPhone'], ['iPad', 'iPad'], ['Android', 'Android'], ['Windows', 'Windows'], ['Mac OS', 'Mac'], ['Linux', 'Linux']].find(([cle]) => agent.includes(cle))?.[1] ?? 'Appareil';
    const navigateur = [['Edg/', 'Edge'], ['SamsungBrowser/', 'Samsung Internet'], ['Firefox/', 'Firefox'], ['Chrome/', 'Chrome'], ['Safari/', 'Safari']].find(([cle]) => agent.includes(cle))?.[1] ?? 'navigateur';
    return `${navigateur} sur ${systeme}`;
}

const dansApplication = () => navigator.userAgent.includes('DonaldAndroid');
const pont = () => (typeof window.DonaldMobile?.activerAlertes === 'function' ? window.DonaldMobile : null);

/** Un navigateur déjà abonné avec une autre clé du serveur doit repartir de zéro. */
async function abonner(cle) {
    const service = await navigator.serviceWorker.ready;
    const attendue = octets(cle);
    let abonnement = await service.pushManager.getSubscription();
    const actuelle = abonnement?.options?.applicationServerKey;
    if (abonnement && actuelle && texteUrl(actuelle) !== texteUrl(attendue)) {
        await abonnement.unsubscribe();
        abonnement = null;
    }
    return abonnement ?? service.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: attendue });
}

function enregistrer(url, abonnement) {
    return envoyer(url, {
        adresse: abonnement.endpoint,
        cle: texteUrl(abonnement.getKey('p256dh')),
        secret: texteUrl(abonnement.getKey('auth')),
        nom: nomAppareil(),
    });
}

/** État de l'appareil : { titre, aide, activable, actif }. */
async function etat() {
    if (dansApplication()) {
        const application = pont();
        if (!application) return { titre: 'Mise à jour nécessaire', aide: 'Installez la dernière version de l’application Donalde pour recevoir les alertes sur ce téléphone.' };
        if (application.alertesActives()) return { titre: 'Alertes actives sur ce téléphone', aide: 'Les rendez-vous sonnent à l’heure même sans réseau. Si le téléphone retarde les autres alertes, autorisez Donalde à fonctionner en arrière-plan : Paramètres › Applications › Donalde › Batterie › Non restreinte.', actif: true };
        return { titre: 'Alertes inactives sur ce téléphone', aide: 'Le téléphone vous demandera d’autoriser les notifications. S’il ne demande rien, autorisez-les dans Paramètres › Applications › Donalde › Notifications.', activable: true };
    }
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        const apple = /iPhone|iPad/.test(navigator.userAgent);
        return { titre: 'Alertes indisponibles ici', aide: apple ? 'Sur iPhone et iPad, ajoutez d’abord Donalde à l’écran d’accueil (Partager › Sur l’écran d’accueil), puis ouvrez-la depuis son icône.' : 'Ce navigateur ne sait pas recevoir d’alertes. Essayez avec Chrome, Edge ou Firefox.' };
    }
    if (Notification.permission === 'denied') return { titre: 'Notifications bloquées', aide: 'Elles ont été refusées pour ce site. Touchez le cadenas près de l’adresse, autorisez les notifications, puis rechargez la page.' };
    const abonnement = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
    if (abonnement && Notification.permission === 'granted') return { titre: 'Alertes actives sur cet appareil', aide: 'Elles arrivent aussitôt, même quand Donalde est fermée.', actif: true, abonnement };
    return { titre: 'Alertes inactives sur cet appareil', aide: 'Le navigateur vous demandera d’autoriser les notifications.', activable: true };
}

async function afficher(zone) {
    const { titre, aide, activable = false, abonnement } = await etat();
    zone.querySelector('[data-alertes-etat]').textContent = titre;
    zone.querySelector('[data-alertes-aide]').textContent = aide;
    zone.querySelector('[data-alertes-activer]').hidden = !activable;
    // Retiré côté serveur ou adresse renouvelée : la page remet les deux d'accord.
    if (abonnement) {
        const aJour = await abonner(zone.dataset.cle);
        await enregistrer(zone.dataset.urlNavigateur, aJour);
    }
}

/** Le téléphone demande ensuite lui-même l'autorisation d'afficher les notifications. */
async function activerApplication(url) {
    const { jeton, chemin } = await envoyer(url, { nom: 'Application Android' });
    pont().activerAlertes(jeton, chemin);
}

async function activer(zone) {
    if (pont()) {
        await activerApplication(zone.dataset.urlAndroid);
        setTimeout(() => afficher(zone).catch(() => {}), 1500);
        return;
    }
    if ((await Notification.requestPermission()) !== 'granted') {
        await afficher(zone);
        return;
    }
    await enregistrer(zone.dataset.urlNavigateur, await abonner(zone.dataset.cle));
    window.location.reload();
}

export function demarrerAlertes() {
    const preparer = () => {
        const zone = document.querySelector('[data-alertes]');
        if (zone) afficher(zone).catch(() => {});
    };
    document.addEventListener('donald:navigation', preparer);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && dansApplication()) preparer();
    });
    document.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest?.('[data-alertes-activer]');
        const zone = bouton?.closest('[data-alertes]');
        if (!zone) return;
        bouton.disabled = true;
        activer(zone)
            .catch(() => {
                zone.querySelector('[data-alertes-aide]').textContent = 'L’activation n’a pas abouti. Vérifiez la connexion, puis réessayez.';
            })
            .finally(() => (bouton.disabled = false));
    });
    preparer();

    // Dans l'application Android, proposé une seule fois, à la première ouverture après la connexion.
    const auto = document.querySelector('[data-alertes-auto]')?.dataset.alertesAuto;
    if (auto && pont()?.alertesAProposer()) {
        activerApplication(auto).then(preparer).catch(() => {});
    }
}
