import { envoyerFormulaire } from './fichiers';
import { demanderConfirmation } from './confirmation';
import { lecture } from './lecteur';

const CLE_OUVERT = 'donalde.volet.ouvert';
/** À partir de cette largeur, le volet se place à côté de la discussion au lieu de la recouvrir (px). */
const LARGEUR_COTE_A_COTE = 1280;
/** Rythme de lecture (ms) : agents au travail, volet ouvert au repos, volet fermé. */
const RYTHME_AGENTS = 5000;
const RYTHME_REPOS = 30000;
const RYTHME_FERME = 45000;

const coteACote = () => window.innerWidth >= LARGEUR_COTE_A_COTE;
const simplifier = (texte) => texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

/**
 * Volet « Tâches et agents » : il s'ouvre et se ferme à droite sans toucher à
 * la discussion. Le serveur rend chaque onglet ; la page le relit régulièrement.
 *
 * Ce composant entoure celui de la discussion : ses noms ne doivent pas s'y retrouver (« relire », « dire »…).
 */
export default ({ url }) => {
    let minuteur = null;
    let minuteurAnnonce = null;
    let demande = 0;
    let dernier = '';
    const deplies = new Set();

    return {
        ...lecture('#volet'),
        voletOuvert: false,
        onglet: 'cours',
        compteurs: { agents: 0, attente: 0, suggerees: 0 },
        chargement: false,
        occupe: false,
        chercher: false,
        recherche: '',
        annonce: { texte: '', ok: true, lien: null },
        fichiersAgent: [],
        fichiersDiscussion: [],

        init() {
            try {
                this.voletOuvert = coteACote() && localStorage.getItem(CLE_OUVERT) === 'oui';
            } catch {
                // Stockage indisponible : volet fermé au départ.
            }
            this.surVisibilite = () => !document.hidden && this.releverVolet();
            document.addEventListener('visibilitychange', this.surVisibilite);
            this.releverVolet();
        },

        destroy() {
            demande++;
            clearTimeout(minuteur);
            clearTimeout(minuteurAnnonce);
            document.removeEventListener('visibilitychange', this.surVisibilite);
            this.quitterFichier();
        },

        libelleBouton() {
            const agents = this.compteurs.agents;
            return `${this.voletOuvert ? 'Fermer' : 'Ouvrir'} les tâches et les agents${agents ? ` (${agents} au travail)` : ''}`;
        },

        basculerVolet() {
            this.quitterFichier();
            this.voletOuvert = !this.voletOuvert;
            this.garder();
            if (this.voletOuvert) this.releverVolet();
            else this.$nextTick(() => document.querySelector('[aria-controls="volet"]')?.focus());
        },

        choisir(onglet) {
            if (this.onglet === onglet) return;
            this.onglet = onglet;
            this.filtrer();
            if (onglet === 'fichiers') return;
            dernier = '';
            this.$refs.volet.innerHTML = '<p class="aide px-4">Un instant…</p>';
            this.releverVolet();
        },

        /** Donalde vient de lancer un agent depuis la discussion : le montrer s'il y a la place. */
        agentLance() {
            if (this.fichier) return; // Un fichier est en lecture : le compteur du bouton suffit.
            if (coteACote()) this.voletOuvert = true;
            this.garder();
            this.onglet = 'cours';
            this.releverVolet();
        },

        /** Sur grand écran, le volet revient comme on l'a laissé. */
        garder() {
            try {
                if (coteACote()) localStorage.setItem(CLE_OUVERT, this.voletOuvert ? 'oui' : 'non');
            } catch {
                // Sans stockage, le choix ne vaut que pour cette page.
            }
        },

        async releverVolet() {
            clearTimeout(minuteur);
            const moi = ++demande;
            const visible = this.voletOuvert && !this.fichier && this.onglet !== 'fichiers';
            const parametres = new URLSearchParams(visible ? { onglet: this.onglet } : { compteurs: '1' });
            this.chargement = true;
            let actif = true;
            try {
                const reponse = await fetch(`${url}?${parametres}`, { headers: { Accept: 'application/json' } });
                if (moi !== demande) return;
                // Session finie : inutile d'insister, la prochaine action ramène à la connexion.
                if (reponse.status === 401) actif = false;
                if (reponse.ok) {
                    const donnees = await reponse.json();
                    if (moi !== demande) return;
                    this.compteurs = donnees.compteurs;
                    if (donnees.html !== null) this.afficher(donnees.html);
                }
            } catch {
                // Réseau coupé : nouvel essai au prochain passage.
            }
            if (moi !== demande) return;
            this.chargement = false;
            const auTravail = this.compteurs.agents + this.compteurs.attente > 0;
            const rythme = !visible ? RYTHME_FERME : (auTravail && this.onglet === 'cours' ? RYTHME_AGENTS : RYTHME_REPOS);
            if (actif) minuteur = setTimeout(() => (document.hidden ? null : this.releverVolet()), rythme);
        },

        /** Remplace le contenu en gardant les lignes dépliées, la position et le focus. */
        afficher(html) {
            const zone = this.$refs.volet;
            if (html === dernier || !zone) return;
            const focus = zone.contains(document.activeElement) ? document.activeElement : null;
            if (focus?.matches('select')) return; // Un choix est en cours : au prochain passage.
            const cle = focus?.closest('[data-cle]')?.dataset.cle;
            const position = zone.scrollTop;
            dernier = html;
            zone.innerHTML = html;
            zone.querySelectorAll('details[data-cle]').forEach((ligne) => (ligne.open = deplies.has(ligne.dataset.cle)));
            zone.scrollTop = position;
            this.filtrer();
            if (cle) zone.querySelector(`[data-cle="${CSS.escape(cle)}"] summary`)?.focus({ preventScroll: true });
        },

        /** Boutons « voir » des lignes rendues par le serveur (fichiers des agents). */
        voirDepuis(evenement) {
            const bouton = evenement.target.closest('[data-voir]');
            if (bouton) this.ouvrirFichier(JSON.parse(bouton.dataset.voir));
        },

        fichiersTrouves() {
            const mots = simplifier(this.recherche).split(/\s+/).filter(Boolean);
            return this.fichiersDiscussion.filter((f) => mots.every((mot) => simplifier(f.nom).includes(mot)));
        },

        surOuverture() {
            this.voletOuvert = true;
        },

        retourListe() {
            this.quitterFichier();
            this.onglet = 'fichiers';
            this.releverVolet();
        },

        retenir(evenement) {
            const cle = evenement.target.dataset?.cle;
            if (!cle) return;
            if (evenement.target.open) deplies.add(cle);
            else deplies.delete(cle);
        },

        ouvrirRecherche() {
            this.chercher = !this.chercher;
            if (this.chercher) {
                this.$nextTick(() => this.$refs.recherche.focus());
            } else {
                this.recherche = '';
                this.filtrer();
            }
        },

        filtrer() {
            const mots = simplifier(this.recherche).split(/\s+/).filter(Boolean);
            this.$refs.volet.querySelectorAll('[data-recherche]').forEach((ligne) => {
                const texte = simplifier(ligne.dataset.recherche);
                ligne.hidden = !mots.every((mot) => texte.includes(mot));
            });
        },

        entree(evenement) {
            if (evenement.shiftKey || evenement.isComposing) return;
            evenement.preventDefault();
            evenement.target.form.requestSubmit();
        },

        /** Boutons du volet : envoyés en arrière-plan, la discussion ne bouge pas. */
        async agir(evenement) {
            evenement.preventDefault();
            evenement.stopPropagation();
            const formulaire = evenement.target;
            const lancement = formulaire.matches('[data-lancement]');
            const corps = new FormData(formulaire, evenement.submitter ?? undefined);
            if (this.occupe) return;
            if (formulaire.dataset.confirmer && !(await demanderConfirmation(formulaire.dataset.confirmer))) return;
            // Un champ de fichier laissé vide envoie un fichier sans nom.
            if (corps.get('fichiers[]')?.size === 0 && !corps.get('fichiers[]').name) corps.delete('fichiers[]');

            this.occupe = true;
            try {
                // getAttribute : « formulaire.action » désigne le champ de ce nom quand il y en a un.
                const reponse = await envoyerFormulaire(formulaire.getAttribute('action'), corps);
                this.annoncer(reponse.message ?? 'C’est fait.', reponse.ok !== false, reponse.lien ?? null);
                if (lancement) {
                    formulaire.reset();
                    this.fichiersAgent = [];
                }
            } catch (erreur) {
                this.annoncer(erreur.message, false);
            } finally {
                this.occupe = false;
            }
            dernier = '';
            document.activeElement?.blur?.();
            await this.releverVolet();
        },

        annoncer(texte, ok = true, lien = null) {
            clearTimeout(minuteurAnnonce);
            this.annonce = { texte, ok, lien };
            minuteurAnnonce = setTimeout(() => (this.annonce = { texte: '', ok: true, lien: null }), lien || !ok ? 12000 : 5000);
        },
    };
};
