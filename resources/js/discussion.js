import { EcouteContinue, garderEcranAllume, parler, arreterParole, reconnaissanceDisponible, messageErreurMicro } from './voix';
import { envoyerFormulaire, oublier, trier } from './fichiers';
import { ecritureContinue, titreReflexion } from './reflexion';

/** Silence (ms) après lequel, en mains libres, la phrase est envoyée à Donalde. */
const SILENCE_ENVOI = 2000;
/** Hauteur maximale de la zone de saisie avant défilement (px). */
const HAUTEUR_SAISIE_MAX = 260;
/** Rythme de lecture de l'avancement d'une réponse (ms). */
const RYTHME_SUIVI = 1200;
const RYTHME_SUIVI_LONG = 2500;

/** Texte à lire à voix haute : sans signes de mise en forme ni tableaux. */
const texteParle = (texte) => texte
    .split('\n')
    .filter((ligne) => !/^\s*\|/.test(ligne))
    .join('\n')
    .replace(/^\s*#{1,6}\s+/gm, '')
    .replace(/\*\*|__|`/g, '')
    .trim();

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
export default ({ urlEnvoyer, urlSuite, urlVoix, conversation = null, messages = [], attente = null, limites }) => {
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
    let minuteurSuivi = null;
    let detruit = false;
    let survols = 0;
    // Réflexion en cours d'écriture, et défilement de son cadre.
    let ecriture = null;
    let enBasDuFil = true;

    return {
        messages,
        conversation,
        saisie: '',
        fichiers: [],
        envoiEnCours: false,
        etape: '',
        fil: [],
        secondes: 0,
        depot: false,
        erreurEnvoi: '',
        copie: null,
        ecoute: false,
        etatMicro: 'arret',
        mainsLibres: false,
        voixActive: true,
        transcription: '',
        erreurMicro: '',
        micro: reconnaissanceDisponible(),
        listeOuverte: false,

        init() {
            ecriture = ecritureContinue((lignes) => {
                this.fil = lignes;
                requestAnimationFrame(() => {
                    const cadre = this.$refs.reflexion;
                    if (cadre && enBasDuFil) cadre.scrollTop = cadre.scrollHeight;
                });
            });
            this.$nextTick(() => {
                this.defiler();
                if (attente) this.attendre(attente);
                if (!window.ResizeObserver || !this.$refs.fil) return;
                observateurFil = new ResizeObserver(() => auDernierMessage && this.defiler());
                observateurFil.observe(this.$refs.fil);
                // Une image qui finit de se charger allonge le fil : rester sur le dernier message.
                observateurFil.observe(this.$refs.fil.firstElementChild);
            });
        },

        destroy() {
            detruit = true;
            clearTimeout(minuteurSuivi);
            ecriture?.vider();
            this.fichiers.forEach(oublier);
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

        suivreReflexion(evenement) {
            const cadre = evenement.target;
            enBasDuFil = cadre.scrollHeight - cadre.scrollTop - cadre.clientHeight < 30;
        },

        titreReflexion,

        /** Une simple consultation se lit dans la réflexion ; sous la réponse, seulement ce qui compte, jamais un nom technique. */
        actionsVisibles: (message) => (message.actions ?? []).filter((action) => action.resume || action.lien || action.boutons?.length || !action.ok),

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
            this.joindre(Array.from(evenement.target.files || []));
            evenement.target.value = '';
        },

        joindre(ajouts) {
            const { fichiers, erreur } = trier(this.fichiers, ajouts, limites);
            this.fichiers = fichiers;
            this.erreurEnvoi = erreur;
        },

        coller(evenement) {
            const ajouts = Array.from(evenement.clipboardData?.files || []);
            if (ajouts.length === 0) return;
            evenement.preventDefault();
            this.joindre(ajouts);
        },

        /** Glisser-déposer : le compteur évite le clignotement en passant d'un élément à l'autre. */
        survoler(evenement, pas) {
            if (!evenement.dataTransfer?.types?.includes('Files')) return;
            evenement.preventDefault();
            survols = Math.max(0, survols + pas);
            this.depot = survols > 0;
        },

        deposer(evenement) {
            survols = 0;
            this.depot = false;
            this.joindre(Array.from(evenement.dataTransfer?.files || []));
        },

        retirerFichier(index) {
            this.fichiers.splice(index, 1).forEach(oublier);
            this.erreurEnvoi = '';
        },

        async envoyer(texte = null) {
            const message = (texte ?? this.saisie).trim();
            const pieces = texte === null ? [...this.fichiers] : [];
            if ((!message && pieces.length === 0) || this.envoiEnCours) return;
            arreterParole();
            this.erreurEnvoi = '';
            // Envoi manuel : on vide le champ et réinitialise la dictée sans couper le micro.
            if (texte === null) {
                clearTimeout(minuteurSilence);
                phrase = '';
                this.saisie = '';
                this.fichiers = [];
                reinitialiserDictée();
            }
            const rang = this.messages.push({ role: 'user', contenu: message, fichiers: pieces, actions: [] }) - 1;
            this.envoiEnCours = true;
            ecriture.vider();
            enBasDuFil = true;
            this.secondes = 0;
            this.etape = pieces.length > 0 ? 'Envoi des fichiers…' : 'Je lis votre message';
            this.$nextTick(() => this.defiler());

            try {
                const corps = new FormData();
                corps.append('suivi', '1');
                if (message) corps.append('message', message);
                if (this.conversation) corps.append('conversation', this.conversation);
                pieces.forEach((f) => corps.append('fichiers[]', f.fichier, f.nom));
                const donnees = await envoyerFormulaire(urlEnvoyer, corps, (part) => {
                    if (pieces.length > 0) this.etape = part < 100 ? `Envoi des fichiers… ${part} %` : 'J’ouvre vos fichiers';
                });
                const nouvelle = this.conversation !== donnees.conversation;
                this.conversation = donnees.conversation;
                if (nouvelle) {
                    // L'adresse suit la conversation : un rechargement la retrouve.
                    const adresse = new URL(window.location.href);
                    adresse.searchParams.set('conversation', donnees.conversation);
                    window.history.replaceState(window.history.state, '', adresse);
                    this.$dispatch('donalde-nouvelle-discussion', donnees.conversation);
                }
                this.messages.splice(rang, 1, donnees.message);
                pieces.forEach(oublier);
                this.attendre(donnees.attente, true);
            } catch (erreur) {
                // Rien n'est parti : le texte et les fichiers reviennent dans la zone de saisie.
                this.messages.splice(rang, 1);
                this.saisie = this.saisie ? `${message}\n${this.saisie}` : message;
                this.fichiers = [...pieces, ...this.fichiers];
                this.erreurEnvoi = `Message non envoyé. ${erreur.message}`;
                this.envoiEnCours = false;
            }
        },

        /** Suit la réponse jusqu'à son arrivée, même après une coupure de réseau ou un rechargement. */
        attendre(id, lireAVoixHaute = false) {
            this.envoiEnCours = true;
            this.etape ||= 'Je réfléchis';
            const debut = Date.now();
            let premiere = !lireAVoixHaute;
            const verifier = async () => {
                try {
                    const reponse = await fetch(urlSuite.replace('__ID__', id), { headers: { Accept: 'application/json' } });
                    if (detruit) return;
                    if (reponse.status === 401 || reponse.status === 404) throw Object.assign(new Error(), { definitif: true });
                    if (reponse.ok) {
                        const etat = await reponse.json();
                        if (etat.fini) {
                            this.terminer(etat.message, lireAVoixHaute);
                            return;
                        }
                        this.etape = etat.etape;
                        this.secondes = etat.secondes;
                        // Page rouverte en cours de route : ce qui est déjà pensé s'affiche d'un coup.
                        ecriture.vers(etat.fil ?? [], premiere);
                        premiere = false;
                    }
                } catch (erreur) {
                    if (erreur.definitif) {
                        this.terminer(null);
                        return;
                    }
                    this.etape = 'Connexion perdue, nouvel essai…';
                }
                if (!detruit) minuteurSuivi = setTimeout(verifier, Date.now() - debut > 60000 ? RYTHME_SUIVI_LONG : RYTHME_SUIVI);
            };
            minuteurSuivi = setTimeout(verifier, lireAVoixHaute ? RYTHME_SUIVI : 0);
        },

        terminer(message, lireAVoixHaute = false) {
            this.envoiEnCours = false;
            this.etape = '';
            ecriture.vider();
            this.messages.push(message ?? {
                role: 'assistant', contenu: 'Ma réponse s’est interrompue. Votre message et vos fichiers sont bien enregistrés : écrivez « continue » pour que je reprenne.', fichiers: [], actions: [],
            });
            this.$nextTick(() => this.defiler());
            if (message?.actions?.some((action) => action.ok && action.outil === 'lancer_travail')) this.$dispatch('donalde-agent-lance');
            if (message && lireAVoixHaute && this.voixActive) this.dire(message.contenu);
        },

        duree() {
            if (this.secondes < 5) return '';
            return this.secondes < 60 ? `${this.secondes} s` : `${Math.floor(this.secondes / 60)} min ${String(this.secondes % 60).padStart(2, '0')}`;
        },

        async copier(message, rang) {
            try {
                await navigator.clipboard.writeText(message.contenu);
                this.copie = rang;
                setTimeout(() => (this.copie = null), 2000);
            } catch {
                this.erreurEnvoi = 'Copie impossible sur ce navigateur.';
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
                await parler(texteParle(texte), urlVoix);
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
