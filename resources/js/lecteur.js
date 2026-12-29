const ZOOMS = [50, 75, 100, 125, 150, 200, 300];

/** Adresses de l'application qui servent un fichier : un lien vers l'une d'elles s'ouvre à droite, où qu'il soit. */
const FICHIER = /^\/(courriels\/\d+\/pieces\/\d+|gestion-des-documents\/\d+\/fichier|gestion-des-documents\/drive\/\d+\/[\w-]+|travaux\/\d+\/fichiers\/\d+|donalde\/messages\/\d+\/fichiers\/\d+|bilans\/\d+\/pdf|fichiers-remplis\/\d+\/(?:avant|apres))$/;

/**
 * Lecture d'un fichier dans un panneau de droite (vue Blade « assistant::volet.fichier ») :
 * commune au volet de la discussion et au lecteur des autres pages.
 *
 * @param {string} racine Sélecteur du panneau
 */
export function lecture(racine) {
    // Hors de l'état réactif : objet technique du lecteur de PDF.
    let pdf = null;
    let ouvertures = 0;

    return {
        fichier: null,
        zoom: 100,
        ouverture: false,
        erreurVue: '',

        /** Ouvre un fichier à côté de la page, qui reste utilisable. */
        async ouvrirFichier(fichier) {
            if (!fichier) return;
            this.quitterFichier();
            const moi = ++ouvertures;
            this.zoom = 100;
            this.erreurVue = '';
            this.ouverture = true;
            this.fichier = { ...fichier };
            this.surOuverture();
            if (!fichier.vue) return this.echecVue(fichier.erreur ?? 'Ce format ne s’affiche pas ici. Téléchargez le document pour l’ouvrir.');
            if (fichier.vue !== 'pdf') return;
            try {
                // Le lecteur de PDF ne se charge qu'au premier PDF ouvert.
                const { montrerPdf } = await import('./pdf');
                await this.$nextTick();
                if (moi !== ouvertures) return;
                const ouvert = await montrerPdf(document.querySelector(`${racine} .vue-pdf`), document.querySelector(`${racine} .vue`), fichier.url, this.zoom);
                if (moi !== ouvertures) {
                    ouvert.detruire();
                    return;
                }
                pdf = ouvert;
                this.ouverture = false;
            } catch (erreur) {
                if (moi === ouvertures) this.echecVue(erreur?.name === 'PasswordException' ? 'Ce PDF est protégé par un mot de passe : téléchargez-le pour l’ouvrir.' : null);
            }
        },

        surOuverture() {},

        echecVue(message = null) {
            this.ouverture = false;
            this.erreurVue = message ?? 'Ce fichier ne s’affiche pas ici. Téléchargez-le pour l’ouvrir.';
        },

        quitterFichier() {
            ouvertures++;
            pdf?.detruire();
            pdf = null;
            this.fichier = null;
        },

        /** @param {number} sens -1 réduit, 1 agrandit, 0 revient à la largeur du panneau */
        zoomer(sens) {
            const rang = ZOOMS.indexOf(this.zoom) + sens;
            this.zoom = sens === 0 ? 100 : ZOOMS[Math.min(ZOOMS.length - 1, Math.max(0, rang))];
            pdf?.zoomer(this.zoom);
        },
    };
}

/** Panneau présent sur toutes les pages ; la discussion a déjà son volet, qui passe avant lui. */
export function lecteurDocuments() {
    let retour = null;

    return {
        ...lecture('#lecteur'),

        init() {
            // La discussion occupe tout l'écran et montre les fichiers dans son propre volet.
            this.surNavigation = () => document.getElementById('volet') && this.fermer();
            document.addEventListener('donald:navigation', this.surNavigation);
        },

        recevoir(fichier) {
            if (document.getElementById('volet')) return;
            if (!this.fichier) retour = document.activeElement;
            this.ouvrirFichier(fichier);
        },

        surOuverture() {
            document.documentElement.classList.add('lecteur-ouvert');
            this.$nextTick(() => this.$root.querySelector('[data-fermer]')?.focus({ preventScroll: true }));
        },

        fermer() {
            if (!this.fichier) return;
            this.quitterFichier();
            document.documentElement.classList.remove('lecteur-ouvert');
            if (retour?.isConnected) retour.focus({ preventScroll: true });
            retour = null;
        },

        // Noms attendus par la vue partagée avec le volet de la discussion.
        basculerVolet() {
            this.fermer();
        },
    };
}

async function ouvrirLien(url) {
    let fichier = { nom: 'Document', vue: null, url: null, erreur: 'Ce document ne s’ouvre pas pour le moment. Réessayez dans un instant.' };
    try {
        const reponse = await fetch(`${url.pathname}?vue=1`, { headers: { Accept: 'application/json' } });
        if (reponse.ok) fichier = await reponse.json();
        else if (reponse.status === 401) return window.location.reload();
        else if (reponse.status === 404) fichier.erreur = 'Ce document n’existe plus.';
    } catch {
        // Réseau coupé : le message par défaut le dit.
    }
    window.dispatchEvent(new CustomEvent('donalde-voir', { detail: fichier }));
}

/** À appeler avant la navigation sans rechargement, qui laisse passer un clic déjà traité. */
export function ouvrirLesFichiersADroite() {
    document.addEventListener('click', (evenement) => {
        const lien = evenement.target.closest?.('a[href]');
        if (!lien || evenement.defaultPrevented || evenement.button !== 0 || evenement.metaKey || evenement.ctrlKey || evenement.shiftKey || evenement.altKey || lien.hasAttribute('download')) return;
        const url = new URL(lien.href, window.location.href);
        if (url.origin !== window.location.origin || !FICHIER.test(url.pathname)) return;
        evenement.preventDefault();
        ouvrirLien(url);
    });
}
