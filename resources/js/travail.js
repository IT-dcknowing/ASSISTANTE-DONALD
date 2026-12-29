/**
 * Suivi d'un travail long de Donalde : relit l'avancement toutes les quelques
 * secondes, affiche les étapes et recharge la page à la fin du travail.
 */
export function travailSuivi({ urlEtat, statut }) {
    return {
        etapes: [],
        libelle: '',
        charge: false,
        minuteur: null,

        init() {
            this.relever();
            this.minuteur = setInterval(() => this.relever(), 4000);
        },

        destroy() {
            clearInterval(this.minuteur);
        },

        async relever() {
            try {
                const reponse = await fetch(urlEtat, { headers: { Accept: 'application/json' } });
                if (!reponse.ok) return;
                const donnees = await reponse.json();
                this.etapes = donnees.etapes ?? [];
                this.libelle = donnees.libelle ?? '';
                this.charge = true;
                this.$nextTick(() => {
                    const journal = this.$refs.journal;
                    if (journal) journal.scrollTop = journal.scrollHeight;
                });
                if (donnees.fini && donnees.statut !== statut) {
                    clearInterval(this.minuteur);
                    window.location.reload();
                }
            } catch {
                // Nouvel essai au prochain passage.
            }
        },
    };
}
