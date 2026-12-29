import { envoyerFormulaire } from './fichiers';
import { demanderConfirmation } from './confirmation';

const CLE_FERMES = 'donalde.groupes.fermes';
const TYPE_GLISSE = 'application/x-donalde-discussion';

function lireFermes() {
    try {
        return JSON.parse(localStorage.getItem(CLE_FERMES)) ?? [];
    } catch {
        return [];
    }
}

/**
 * Liste des discussions rangées par groupes. Ranger, créer ou renommer relit
 * seulement cette liste : la discussion ouverte, le texte en cours de saisie et
 * le micro ne sont pas interrompus.
 */
export default ({ urlListe, urlRanger, ouverte = null }) => ({
    fermes: lireFermes(),
    creation: false,
    aRanger: null,
    cible: null,
    erreurListe: '',

    basculerGroupe(id) {
        this.fermes = this.fermes.includes(id) ? this.fermes.filter((f) => f !== id) : [...this.fermes, id];
        try {
            localStorage.setItem(CLE_FERMES, JSON.stringify(this.fermes));
        } catch {
            // Navigation privée : l'état ne vaut que pour cette page.
        }
    },

    nouveauGroupe(conversation = null) {
        this.aRanger = conversation;
        this.creation = true;
        this.$nextTick(() => this.$refs.nomGroupe.focus());
    },

    /** Formulaires de groupe ; les autres (renommer, supprimer une discussion) suivent leur cours. */
    async envoyer(evenement) {
        const formulaire = evenement.target;
        if (!formulaire.matches('[data-liste]')) return;
        evenement.preventDefault();
        evenement.stopPropagation();
        if (formulaire.dataset.confirmer && !(await demanderConfirmation(formulaire.dataset.confirmer, { confirmer: 'Supprimer' }))) return;
        if (await this.poster(formulaire.getAttribute('action'), new FormData(formulaire))) {
            if (this.creation) formulaire.reset();
            this.creation = false;
        }
    },

    rangerDans(conversation, groupe) {
        const corps = new FormData();
        corps.append('_method', 'PATCH');
        corps.append('groupe', groupe ?? '');
        return this.poster(urlRanger.replace('/0/', `/${conversation}/`), corps);
    },

    async poster(url, corps) {
        this.erreurListe = '';
        if (ouverte) corps.append('ouverte', ouverte);
        try {
            this.afficher((await envoyerFormulaire(url, corps)).html);
            return true;
        } catch (erreur) {
            this.erreurListe = erreur.message;
            return false;
        }
    },

    /** Une discussion vient de commencer : elle apparaît dans la liste. */
    async actualiser(conversation) {
        ouverte = conversation;
        try {
            const reponse = await fetch(`${urlListe}?ouverte=${conversation}`, { headers: { Accept: 'application/json' } });
            if (reponse.ok) this.afficher((await reponse.json()).html);
        } catch {
            // La liste se mettra à jour à la prochaine page.
        }
    },

    afficher(html) {
        if (this.$refs.liste) this.$refs.liste.innerHTML = html;
    },

    prendre(evenement) {
        const lien = evenement.target.closest?.('[data-discussion]');
        if (!lien) return;
        evenement.dataTransfer.setData(TYPE_GLISSE, lien.dataset.discussion);
        evenement.dataTransfer.effectAllowed = 'move';
    },

    groupeSous(evenement) {
        if (!evenement.dataTransfer?.types?.includes(TYPE_GLISSE)) return null;
        return evenement.target.closest?.('[data-groupe]') ?? null;
    },

    survolerGroupe(evenement) {
        const zone = this.groupeSous(evenement);
        if (!zone) return;
        evenement.preventDefault();
        this.cible = zone.dataset.groupe === '' ? '' : Number(zone.dataset.groupe);
    },

    quitterGroupe(evenement) {
        if (!evenement.relatedTarget?.closest?.('[data-groupe]')) this.cible = null;
    },

    lacher(evenement) {
        const zone = this.groupeSous(evenement);
        if (!zone) return;
        evenement.preventDefault();
        this.cible = null;
        this.rangerDans(evenement.dataTransfer.getData(TYPE_GLISSE), zone.dataset.groupe || null);
    },
});
