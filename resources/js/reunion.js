import { EcouteContinue, garderEcranAllume, messageErreurMicro, reconnaissanceDisponible } from './voix';
import { demanderConfirmation } from './confirmation';

/** Envoi des phrases au serveur toutes les 20 secondes. */
const INTERVALLE_ENVOI = 20000;
/** Durée d'un morceau audio (transcription serveur). */
const DUREE_MORCEAU = 60000;
/** Phrases affichées à l'écran : la transcription complète reste sur le serveur. */
const PHRASES_AFFICHEES = 40;
/** Morceaux audio gardés en mémoire si le réseau est coupé (environ 15 minutes). */
const MORCEAUX_MAX = 15;

const jeton = () => document.querySelector('meta[name="csrf-token"]').content;

function choisirFormatAudio() {
    if (typeof MediaRecorder === 'undefined') return null;
    return ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'].find((type) => MediaRecorder.isTypeSupported(type)) ?? '';
}

export function horodatage(s) {
    return `${String(Math.floor(s / 3600)).padStart(2, '0')}:${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
}

/**
 * Enregistreur de réunion, unique pour toute l'application (magasin Alpine
 * « reunion »). Il vit en dehors du contenu de la page : grâce à la navigation
 * sans rechargement, l'écoute continue quand on change de page, et une
 * pastille « Réunion en cours » reste visible partout.
 *
 * Il envoie la transcription au serveur par petits lots (rien n'est perdu si
 * la page se recharge) et, si la transcription serveur est branchée,
 * enregistre l'audio par morceaux d'une minute.
 */
export function enregistreurReunion() {
    // Hors de l'état réactif d'Alpine : objets techniques du micro.
    let ecouteur = null;
    let libererEcran = null;
    let minuteurEnvoi = null;
    let chrono = null;
    let flux = null;
    let enregistreur = null;
    let minuteurMorceau = null;
    let attente = [];
    let morceaux = [];
    let envoiEnCours = false;
    let audioEnCours = false;
    let sequence = 0;
    let debutMs = 0;

    const cle = () => `donald-reunion-${magasin.reunion?.id}`;
    const secondes = () => Math.max(0, Math.floor((Date.now() - debutMs) / 1000));
    const memoriser = () => {
        try {
            localStorage.setItem(cle(), JSON.stringify(attente));
        } catch {
            // Stockage indisponible (navigation privée) : l'envoi régulier suffit.
        }
    };

    const magasin = {
        /** @type {null|{id: number, titre: string, urlPage: string, urlSegments: string, urlAudio: ?string, urlTerminer: string, debut: string, derniereSequence: number}} */
        reunion: null,
        surPage: false,
        phrases: [],
        provisoire: '',
        etat: 'arret',
        duree: '00:00:00',
        nonEnvoyees: 0,
        morceauxEnAttente: 0,
        dernierEnvoi: '',
        erreur: '',
        disponible: reconnaissanceDisponible(),
        audio: false,

        init() {
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') this.envoyer(true);
            });
            window.addEventListener('pagehide', () => this.envoyer(true));
            // Fermer l'onglet ou recharger couperait le micro : le navigateur demande confirmation.
            window.addEventListener('beforeunload', (evenement) => {
                if (this.enregistre) {
                    evenement.preventDefault();
                    evenement.returnValue = '';
                }
            });
        },

        get enregistre() {
            return this.etat === 'ecoute' || this.etat === 'pause';
        },

        /** La page (ou la pastille) fait connaître la réunion en cours. Sans effet si elle est déjà suivie. */
        connaitre(reunion, derniers = []) {
            if (!reunion) {
                this.oublier();
                return;
            }
            if (this.reunion?.id === reunion.id) return;
            this.liberer();
            this.reunion = reunion;
            this.audio = Boolean(reunion.urlAudio);
            debutMs = new Date(reunion.debut).getTime();
            this.phrases = derniers;
            try {
                attente = JSON.parse(localStorage.getItem(cle()) || '[]');
            } catch {
                attente = [];
            }
            sequence = Math.max(reunion.derniereSequence ?? 0, ...attente.map((s) => s.sequence), 0);
            this.nonEnvoyees = attente.length;
            this.tic();
            chrono = setInterval(() => this.tic(), 1000);
            minuteurEnvoi = setInterval(() => this.envoyer(), INTERVALLE_ENVOI);
            this.envoyer();
        },

        /** Plus aucune réunion en cours côté serveur. */
        oublier() {
            if (this.reunion && !this.enregistre) this.liberer();
        },

        tic() {
            this.duree = horodatage(secondes());
        },

        /** Ouvre le micro : uniquement sur un clic (le navigateur l'exige). */
        demarrer() {
            if (!this.reunion) return;
            if (!this.disponible) {
                this.erreur = messageErreurMicro('indisponible');
                return;
            }
            this.erreur = '';
            ecouteur?.arreter();
            ecouteur = new EcouteContinue({
                prioritaire: true,
                surFinal: (texte) => this.ajouter(texte),
                surProvisoire: (texte) => (this.provisoire = texte),
                surEtat: (etat, code) => {
                    if (this.etat === 'fin') return;
                    this.etat = etat;
                    if (etat === 'erreur') {
                        this.erreur = messageErreurMicro(code);
                        this.arreterAudio();
                        libererEcran?.();
                        libererEcran = null;
                    }
                },
            });
            if (!ecouteur.demarrer()) return;
            libererEcran ??= garderEcranAllume();
            if (this.reunion.urlAudio) this.demarrerAudio();
        },

        pause() {
            ecouteur?.suspendre();
            this.arreterAudio();
            this.envoyer();
        },

        reprendre() {
            if (ecouteur?.actif) {
                this.erreur = '';
                ecouteur.reprendre();
                if (this.reunion?.urlAudio) this.demarrerAudio();
            } else {
                this.demarrer();
            }
        },

        ajouter(texte) {
            sequence += 1;
            const segment = { sequence, debut: secondes(), texte };
            attente.push(segment);
            memoriser();
            this.nonEnvoyees = attente.length;
            this.phrases.push({ texte, debut: segment.debut });
            if (this.phrases.length > PHRASES_AFFICHEES) this.phrases.splice(0, this.phrases.length - PHRASES_AFFICHEES);
        },

        horodatage,

        /** Envoie les phrases en attente ; un lot renvoyé deux fois n'est enregistré qu'une fois. */
        async envoyer(avantDepart = false) {
            if (!this.reunion || envoiEnCours || attente.length === 0) return true;
            envoiEnCours = true;
            const lot = attente.slice(0, 300);
            try {
                const reponse = await fetch(this.reunion.urlSegments, {
                    method: 'POST',
                    keepalive: avantDepart,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': jeton() },
                    body: JSON.stringify({ segments: lot }),
                });
                if (reponse.status === 409) {
                    // Réunion terminée ailleurs : on arrête tout.
                    attente = [];
                    memoriser();
                    const surPage = this.surPage;
                    this.liberer();
                    if (surPage) window.location.reload();
                    return false;
                }
                if (!reponse.ok) throw new Error(String(reponse.status));
                const envoyees = new Set(lot.map((s) => s.sequence));
                attente = attente.filter((s) => !envoyees.has(s.sequence));
                memoriser();
                this.dernierEnvoi = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                return true;
            } catch {
                return false; // Nouvel essai au prochain envoi : les phrases restent en mémoire.
            } finally {
                envoiEnCours = false;
                this.nonEnvoyees = attente.length;
            }
        },

        async demarrerAudio() {
            if (enregistreur || !navigator.mediaDevices?.getUserMedia) return;
            const format = choisirFormatAudio();
            if (format === null) return;
            try {
                flux ??= await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            } catch {
                this.audio = false;
                return;
            }
            this.audio = true;
            this.morceau(format);
        },

        /** Un enregistreur par minute : chaque morceau est un fichier audio complet, transcriptible seul. */
        morceau(format) {
            if (!flux) return;
            const debutMorceau = secondes();
            const morceauxAudio = [];
            const enregistrement = new MediaRecorder(flux, format ? { mimeType: format } : undefined);
            enregistrement.ondataavailable = (e) => e.data.size && morceauxAudio.push(e.data);
            enregistrement.onstop = () => {
                if (morceauxAudio.length) {
                    morceaux.push({ blob: new Blob(morceauxAudio, { type: enregistrement.mimeType || 'audio/webm' }), debut: debutMorceau, duree: Math.max(1, secondes() - debutMorceau) });
                    if (morceaux.length > MORCEAUX_MAX) morceaux.shift();
                    this.morceauxEnAttente = morceaux.length;
                    this.envoyerAudio();
                }
                if (enregistreur === enregistrement) {
                    enregistreur = null;
                    if (this.etat === 'ecoute') this.morceau(format);
                }
            };
            enregistreur = enregistrement;
            enregistrement.start();
            minuteurMorceau = setTimeout(() => enregistrement.state === 'recording' && enregistrement.stop(), DUREE_MORCEAU);
        },

        arreterAudio() {
            clearTimeout(minuteurMorceau);
            const enCours = enregistreur;
            enregistreur = null;
            if (enCours?.state === 'recording') enCours.stop();
        },

        async envoyerAudio() {
            const urlAudio = this.reunion?.urlAudio;
            if (audioEnCours || !urlAudio) return;
            audioEnCours = true;
            try {
                while (morceaux.length) {
                    const { blob, debut: debutMorceau, duree } = morceaux[0];
                    const formulaire = new FormData();
                    formulaire.append('audio', blob, `morceau.${blob.type.includes('mp4') ? 'mp4' : blob.type.includes('ogg') ? 'ogg' : 'webm'}`);
                    formulaire.append('debut', String(debutMorceau));
                    formulaire.append('duree', String(duree));
                    const reponse = await fetch(urlAudio, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': jeton() }, body: formulaire });
                    if (!reponse.ok && reponse.status !== 422) break; // Réseau coupé : on réessaiera au prochain morceau.
                    morceaux.shift();
                    this.morceauxEnAttente = morceaux.length;
                }
            } catch {
                // Réessai au prochain morceau.
            } finally {
                audioEnCours = false;
            }
        },

        /** Termine : arrête l'écoute, envoie tout ce qui reste, puis demande le compte rendu. */
        async terminer() {
            if (!this.reunion || this.etat === 'fin') return;
            if (!(await demanderConfirmation('Terminer la réunion ? Donalde rédigera le compte rendu.'))) return;
            const urlTerminer = this.reunion.urlTerminer;
            this.etat = 'fin';
            clearInterval(minuteurEnvoi);
            ecouteur?.arreter();
            this.arreterAudio();
            await new Promise((resolve) => setTimeout(resolve, 400));
            for (let essai = 0; essai < 5 && attente.length; essai++) {
                await this.envoyer();
            }
            const limite = Date.now() + 20000;
            while ((morceaux.length || audioEnCours) && Date.now() < limite) {
                await this.envoyerAudio();
                await new Promise((resolve) => setTimeout(resolve, 500));
            }
            try {
                localStorage.removeItem(cle());
            } catch {
                // Rien à nettoyer.
            }
            this.liberer();
            this.etat = 'fin';

            // Envoi classique du formulaire : la page du compte rendu s'ouvre.
            const formulaire = document.createElement('form');
            formulaire.method = 'POST';
            formulaire.action = urlTerminer;
            formulaire.hidden = true;
            const champ = document.createElement('input');
            champ.type = 'hidden';
            champ.name = '_token';
            champ.value = jeton();
            formulaire.append(champ);
            document.body.append(formulaire);
            formulaire.submit();
        },

        /** Arrête tout sans rien demander (réunion terminée ailleurs, ou changement de réunion). */
        liberer() {
            clearInterval(chrono);
            clearInterval(minuteurEnvoi);
            const ancien = ecouteur;
            ecouteur = null;
            ancien?.arreter();
            this.arreterAudio();
            flux?.getTracks().forEach((piste) => piste.stop());
            flux = null;
            libererEcran?.();
            libererEcran = null;
            morceaux = [];
            attente = [];
            this.reunion = null;
            this.phrases = [];
            this.provisoire = '';
            this.etat = 'arret';
            this.erreur = '';
            this.nonEnvoyees = 0;
            this.morceauxEnAttente = 0;
            this.dernierEnvoi = '';
        },
    };

    return magasin;
}

/**
 * Page « Réunion en cours » : affiche l'enregistreur global en grand.
 */
export function reunionDirecte({ reunion, derniers = [], demarrer = false }) {
    return {
        init() {
            this.$store.reunion.connaitre(reunion, derniers);
            this.$store.reunion.surPage = true;
            // Juste après le clic « Démarrer l'enregistrement » de la page précédente.
            if (demarrer && !this.$store.reunion.enregistre) this.$store.reunion.demarrer();
        },

        destroy() {
            this.$store.reunion.surPage = false;
        },
    };
}

/**
 * Page du compte rendu en cours de rédaction : se recharge quand il est prêt.
 */
export function reunionAttente({ urlEtat, statut }) {
    return {
        minuteur: null,

        init() {
            this.minuteur = setInterval(async () => {
                try {
                    const reponse = await fetch(urlEtat, { headers: { Accept: 'application/json' } });
                    const donnees = await reponse.json();
                    if (donnees.statut !== statut) {
                        clearInterval(this.minuteur);
                        window.location.reload();
                    }
                } catch {
                    // Nouvel essai au prochain passage.
                }
            }, 10000);
        },

        destroy() {
            clearInterval(this.minuteur);
        },
    };
}
