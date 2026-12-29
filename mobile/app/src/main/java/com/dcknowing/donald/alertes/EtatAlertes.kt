package com.dcknowing.donald.alertes

import org.json.JSONArray
import org.json.JSONObject

/** Une alerte prête à afficher. [discret] est la seule partie visible sur un écran verrouillé. */
data class Alerte(
    val cle: String,
    val titre: String,
    val texte: String,
    val discret: String,
    val lien: String,
    val urgente: Boolean,
    val silencieuse: Boolean,
) {
    /** Rendez-vous et urgences prennent tout l'écran, sauf pendant les heures sans son. */
    val pleinEcran: Boolean get() = urgente && !silencieuse
}

/** Rappel à heure fixe que le téléphone fait sonner lui-même, même sans réseau. */
data class RappelProgramme(val quandMs: Long, val alerte: Alerte)

/**
 * Ce que l'application retient entre deux relèves. Sans dépendance à Android :
 * la règle « ne jamais sonner deux fois pour la même chose » se vérifie seule.
 */
class EtatAlertes(private val donnees: JSONObject = JSONObject()) {
    var jeton: String?
        get() = donnees.optString("jeton").ifBlank { null }
        set(valeur) { donnees.put("jeton", valeur ?: "") }

    /** Chemin de la relève, donné par le serveur à l'activation. */
    var chemin: String
        get() = donnees.optString("chemin").ifBlank { CHEMIN_DEFAUT }
        set(valeur) { donnees.put("chemin", valeur) }

    /** L'activation a déjà été proposée : un refus n'est pas redemandé à chaque ouverture. */
    var proposee: Boolean
        get() = donnees.optBoolean("proposee")
        set(valeur) { donnees.put("proposee", valeur) }

    val depuis: String? get() = donnees.optString("depuis").ifBlank { null }

    fun rappels(): List<RappelProgramme> {
        val liste = donnees.optJSONArray("rappels") ?: return emptyList()
        return (0 until liste.length()).map { i ->
            val r = liste.getJSONObject(i)
            RappelProgramme(r.getLong("quand"), lireAlerte(r, urgente = true, silencieuse = r.optBoolean("silencieux")))
        }
    }

    /**
     * Range la réponse du serveur et renvoie les alertes à montrer maintenant.
     * Un rappel que le téléphone a déjà fait sonner n'est pas répété quand le
     * serveur le signale à son tour (même clé).
     */
    fun recevoir(reponse: JSONObject, versMillisecondes: (String) -> Long): List<Alerte> {
        val nouvelles = mutableListOf<Alerte>()
        val alertes = reponse.optJSONArray("alertes") ?: JSONArray()
        for (i in 0 until alertes.length()) {
            val a = alertes.getJSONObject(i)
            val id = a.getString("id")
            val alerte = lireAlerte(a, urgente = a.optBoolean("alerte"), silencieuse = a.optBoolean("silencieux"))
            if (vu(id) || sonne(alerte.cle)) {
                noter(VUES, id)
                continue
            }
            noter(VUES, id)
            noter(SONNEES, alerte.cle)
            // Une clé peut revenir plus tard (deuxième rappel d'un même point) : seul le doublon immédiat est écarté.
            nouvelles += alerte
        }

        val rappels = JSONArray()
        val prevus = reponse.optJSONArray("a_programmer") ?: JSONArray()
        for (i in 0 until prevus.length()) {
            val r = prevus.getJSONObject(i)
            if (!sonne(r.getString("cle"))) {
                rappels.put(JSONObject(r.toString()).put("quand", versMillisecondes(r.getString("quand"))))
            }
        }
        donnees.put("rappels", rappels)
        donnees.put("depuis", reponse.getString("maintenant"))
        return nouvelles
    }

    /** Le rappel dont l'heure est venue, retiré de la liste ; null s'il a été annulé ou déjà montré. */
    fun faireSonner(cle: String): Alerte? {
        val rappel = rappels().firstOrNull { it.alerte.cle == cle } ?: return null
        val restants = JSONArray()
        val liste = donnees.getJSONArray("rappels")
        for (i in 0 until liste.length()) {
            if (liste.getJSONObject(i).getString("cle") != cle) restants.put(liste.getJSONObject(i))
        }
        donnees.put("rappels", restants)
        if (sonne(cle)) return null
        noter(SONNEES, cle)
        return rappel.alerte
    }

    fun oublier() {
        donnees.remove("jeton")
        donnees.remove("rappels")
        donnees.remove("depuis")
    }

    override fun toString(): String = donnees.toString()

    private fun lireAlerte(o: JSONObject, urgente: Boolean, silencieuse: Boolean = false) = Alerte(
        cle = o.getString("cle"),
        titre = o.optString("titre", "Donalde"),
        texte = o.optString("texte"),
        discret = o.optString("discret", "Donalde a une information pour vous"),
        lien = o.optString("lien", "/"),
        urgente = urgente,
        silencieuse = silencieuse,
    )

    private fun vu(id: String) = contient(VUES, id)

    /** Seules les clés à heure fixe sont datées, donc uniques : les autres peuvent légitimement revenir. */
    private fun sonne(cle: String) = PREFIXES_DATES.any(cle::startsWith) && contient(SONNEES, cle)

    private fun contient(liste: String, valeur: String): Boolean {
        val tableau = donnees.optJSONArray(liste) ?: return false
        return (0 until tableau.length()).any { tableau.getString(it) == valeur }
    }

    private fun noter(liste: String, valeur: String) {
        if (contient(liste, valeur)) return
        val ancien = donnees.optJSONArray(liste) ?: JSONArray()
        val nouveau = JSONArray()
        for (i in maxOf(0, ancien.length() - MEMOIRE + 1) until ancien.length()) nouveau.put(ancien.getString(i))
        donnees.put(liste, nouveau.put(valeur))
    }

    companion object {
        const val CHEMIN_DEFAUT = "/passerelle/v1/alertes"
        private const val VUES = "vues"
        private const val SONNEES = "sonnees"
        private const val MEMOIRE = 200
        private val PREFIXES_DATES = listOf("evenement:", "tache-heure:", "tache-plan:")
    }
}
