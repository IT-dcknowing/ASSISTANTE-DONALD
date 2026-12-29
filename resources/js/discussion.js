import { EcouteContinue, garderEcranAllume, parler, arreterParole, reconnaissanceDisponible, messageErreurMicro } from './voix';

/** Silence (ms) après lequel, en mains libres, la phrase est envoyée à Donalde. */
const SILENCE_ENVOI = 2000;
/** Hauteur maximale de la zone de saisie avant défilement (px). */
const HAUTEUR_SAISIE_MAX = 260;

/**
 * Composant Alpine de l'écran « Discussion avec Donalde ».
 *
 * Bouton micro : un clic ouvre le micro, le bouton devient « Arrêter » (carré
 * qui pulse). Le texte s'écrit dans la zone de saisie pendant que vous parlez ;
 * rien n'est envoyé tant que vous ne cliquez pas sur Envoyer. Le micro reste
 * ouvert, même pendant les silences, jusqu'au second clic.
 *
 * Mode mains libres (à activer soi-même) : chaque phrase part après une pause
 * de 2 secondes et Donalde répond à voix haute.
 */
export default ({ urlEnvoyer, urlVoix, conversation = null, messages = [] }) => {
    // Hors de l'état réactif d'Alpine : objets techniques du micro.
    let ecouteur = null;
    let libererEcran = null;
    let minuteurSilence = null;
    let phrase = '';
    let enArret = false;
    let reinitialiserDictée = () => {};
    // Fil de messages : suit le dernier message quand sa hauteur change (clavier, champ agrandi).
    let observateurFil = null;
    let auDernierMessage = true;

    return {
        messages,
        conversation,
        saisie: '',
        fichiers: [],
        envoiEnCours: false,
        ecoute: false,
        etatMicro: 'arret',
        mainsLibres: false,
        voixActive: true,
        transcription: '',
        erreurMicro: '',
        micro: reconnaissanceDisponible(),
        listeOuverte: false,

        init() {
            this.$nextTick(() => {
                this.defiler();
                if (!window.ResizeObserver || !this.$refs.fil) return;
                observateurFil = new ResizeObserver(() => auDernierMessage && this.defiler());
                observateurFil.observe(this.$refs.fil);
            });
        },

        destroy() {
            observateurFil?.disconnect();
            this.arreterMicro();
            arreterParole();
        },

        /** Va au dernier message ; une discussion vide reste en haut, sinon l'accueil est coupé. */
        defiler() {
            const zone = this.$refs.fil;
            if (zone && this.messages.length > 0) zone.scrollTop = zone.scrollHeight;
        },

        suivreDefilement() {
            const zone = this.$refs.fil;
            auDernierMessage = zone.scrollHeight - zone.scrollTop - zone.clientHeight < 60;
        },

        /** La zone de saisie grandit avec le texte, jusqu'à une limite. */
        ajuster(champ) {
            if (!champ) return;
            champ.style.height = 'auto';
            champ.style.height = `${Math.min(champ.scrollHeight, HAUTEUR_SAISIE_MAX)}px`;
        },

        toucheEntree(evenement) {
            if (evenement.shiftKey || evenement.isComposing) return;
            evenement.preventDefault();
            this.envoyer();
        },

        ajouterFichiers(evenement) {
            const ajouts = Array.from(evenement.target.files || []);
            this.fichiers = [...this.fichiers, ...ajouts].slice(0, 10);
            evenement.target.value = '';
        },

        coller(evenement) {
            const items = Array.from(evenement.clipboardData?.items || []);
            const ajouts = [];
            for (const item of items) {
                if (item.kind === 'file') {
                    const fichier = item.getAsFile();
                    if (fichier) ajouts.push(fichier);
                }
            }
            if (ajouts.length > 0) {
                evenement.preventDefault();
                this.fichiers = [...this.fichiers, ...ajouts].slice(0, 10);
            }
        },

        retirerFichier(index) {
            this.fichiers.splice(index, 1);
        },

        async envoyer(texte = null) {
            const message = (texte ?? this.saisie).trim();
            const pieces = texte === null ? [...this.fichiers] : [];
            if ((!message && pieces.length === 0) || this.envoiEnCours) return;
            arreterParole();
            // Envoi manuel : on vide le champ et réinitialise la dictée sans couper le micro.
            if (texte === null) {
                clearTimeout(minuteurSilence);
                phrase = '';
                this.saisie = '';
                this.fichiers = [];
                reinitialiserDictée();
            }
            const etiquettePieces = pieces.length > 0 ? `\n[Pièces jointes : ${pieces.map((f) => f.name).join(', ')}]` : '';
            this.messages.push({ role: 'user', contenu: (message || 'Fichier(s) envoyé(s)') + etiquettePieces });
            this.envoiEnCours = true;
            this.$nextTick(() => this.defiler());

            try {
                const csrf = document.querySelector('meta[name="csrf-token"]').content;
                let corps;
                const entetes = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf };
                if (pieces.length > 0) {
                    corps = new FormData();
                    if (message) corps.append('message', message);
                    if (this.conversation) corps.append('conversation', this.conversation);
                    pieces.forEach((f) => corps.append('fichiers[]', f));
                } else {
                    entetes['Content-Type'] = 'application/json';
                    corps = JSON.stringify({ message, conversation: this.conversation });
                }
                const reponse = await fetch(urlEnvoyer, { method: 'POST', headers: entetes, body: corps });
                const donnees = await reponse.json();
                if (!reponse.ok) throw new Error(donnees.message || 'Erreur');
                const nouvelle = this.conversation !== donnees.conversation;
                this.conversation = donnees.conversation;
                if (nouvelle) {
                    // L'adresse suit la conversation : un rechargement la retrouve.
                    const adresse = new URL(window.location.href);
                    adresse.searchParams.set('conversation', donnees.conversation);
                    window.history.replaceState(window.history.state, '', adresse);
                }
                this.messages.push({ role: 'assistant', contenu: donnees.reponse, actions: donnees.actions || [] });
                this.envoiEnCours = false;
                this.$nextTick(() => this.defiler());
                if (this.voixActive) this.dire(donnees.reponse);
            } catch (erreur) {
                this.messages.push({ role: 'assistant', contenu: "Je n'ai pas pu traiter la demande : " + erreur.message, erreur: true });
            } finally {
                this.envoiEnCours = false;
                this.$nextTick(() => this.defiler());
            }
        },

        basculerVoix() {
            this.voixActive = !this.voixActive;
            if (!this.voixActive) {
                arreterParole();
            }
        },

        /** Donalde parle : le micro se met en pause pour ne pas s'entendre, puis reprend. */
        async dire(texte) {
            ecouteur?.suspendre();
            try {
                await parler(texte, urlVoix);
            } finally {
                ecouteur?.reprendre();
            }
        },

        /**
         * Callbacks partagés pour écrire la dictée directement dans le champ de saisie.
         */
        callbacksSaisie({ surFinal = null, surProvisoire = null } = {}) {
            let avantProvisoire = null;
            const joindre = (debut, suite) => [debut, suite].filter((t) => t && t.trim()).join(debut && /\s$/.test(debut) ? '' : ' ');
            reinitialiserDictée = () => {
                avantProvisoire = null;
            };

            return {
                surFinal: (texte) => {
                    this.saisie = joindre(avantProvisoire ?? this.saisie, texte);
                    avantProvisoire = null;
                    surFinal?.(texte);
                },
                surProvisoire: (provisoire) => {
                    if (enArret) return;
                    if (avantProvisoire === null) avantProvisoire = this.saisie;
                    this.saisie = provisoire ? joindre(avantProvisoire, provisoire) : avantProvisoire;
                    if (!provisoire) avantProvisoire = null;
                    surProvisoire?.(provisoire);
                },
            };
        },

        /**
         * Bouton micro : ouvre le micro, ou l'arrête s'il est ouvert. Le texte
         * provisoire puis définitif s'écrit dans la zone de saisie.
         */
        dicter() {
            if (this.ecoute) {
                this.arreterMicro();
                return;
            }
            this.ouvrirMicro(this.callbacksSaisie());
        },

        basculerMainsLibres() {
            if (this.mainsLibres) {
                this.arreterMicro();
                return;
            }
            this.arreterMicro();
            this.mainsLibres = true;
            this.voixActive = true;
            this.ouvrirMicro(this.callbacksSaisie({
                surFinal: (texte) => {
                    phrase = `${phrase} ${texte}`.trim();
                    this.programmerEnvoi();
                },
                surProvisoire: (provisoire) => {
                    if (provisoire) clearTimeout(minuteurSilence);
                    else this.programmerEnvoi();
                },
            }));
        },

        programmerEnvoi() {
            clearTimeout(minuteurSilence);
            if (!phrase) return;
            minuteurSilence = setTimeout(async () => {
                if (this.envoiEnCours) {
                    this.programmerEnvoi();
                    return;
                }
                const texte = phrase;
                phrase = '';
                this.saisie = '';
                await this.envoyer(texte);
            }, SILENCE_ENVOI);
        },

        ouvrirMicro({ surFinal, surProvisoire }) {
            arreterParole();
            this.erreurMicro = '';
            this.transcription = '';
            phrase = '';
            ecouteur = new EcouteContinue({
                surFinal,
                surProvisoire,
                surEtat: (etat, code) => {
                    this.etatMicro = etat;
                    if (etat === 'erreur') {
                        const message = messageErreurMicro(code);
                        this.arreterMicro();
                        this.erreurMicro = message;
                    }
                },
            });
            this.ecoute = true;
            if (!ecouteur.demarrer()) return;
            libererEcran = garderEcranAllume();
        },

        arreterMicro() {
            enArret = true;
            clearTimeout(minuteurSilence);
            const ancien = ecouteur;
            ecouteur = null;
            ancien?.arreter();
            libererEcran?.();
            libererEcran = null;
            phrase = '';
            reinitialiserDictée();
            this.ecoute = false;
            this.mainsLibres = false;
            this.etatMicro = 'arret';
            this.transcription = '';
            this.erreurMicro = '';
            enArret = false;
        },

        relire(texte) {
            this.dire(texte);
        },
    };
};
