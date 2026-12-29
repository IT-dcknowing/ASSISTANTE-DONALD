package com.dcknowing.donald.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.util.concurrent.TimeUnit

data class ResultatConnexion(
    val doubleAuthRequise: Boolean = false,
    val defi: String? = null,
    val message: String? = null,
)

class ApiException(val code: Int, override val message: String) : Exception(message)

/**
 * Client HTTP pour l'API mobile Donalde v1 (/passerelle/v1).
 */
class ClientApiDonald(private val session: CoffreSession) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(20, TimeUnit.SECONDS)
        .readTimeout(45, TimeUnit.SECONDS)
        .build()

    private val jsonType = "application/json; charset=utf-8".toMediaType()

    suspend fun connexion(email: String, motDePasse: String, appareil: String): ResultatConnexion =
        withContext(Dispatchers.IO) {
            val corps = JSONObject()
                .put("email", email.trim())
                .put("password", motDePasse)
                .put("appareil", appareil)
            val rep = appel("POST", "/connexion", corps, avecJeton = false)
            if (rep.optBoolean("double_auth", false)) {
                ResultatConnexion(
                    doubleAuthRequise = true,
                    defi = rep.getString("defi"),
                    message = rep.optString("message", "Code 2FA requis"),
                )
            } else {
                enregistrerSession(rep)
                ResultatConnexion()
            }
        }

    suspend fun doubleAuth(defi: String, code: String): Unit = withContext(Dispatchers.IO) {
        val corps = JSONObject().put("defi", defi).put("code", code.trim())
        val rep = appel("POST", "/connexion/double-auth", corps, avecJeton = false)
        enregistrerSession(rep)
    }

    suspend fun deconnexion(): Unit = withContext(Dispatchers.IO) {
        runCatching { appel("POST", "/deconnexion", JSONObject()) }
        session.vider()
    }

    suspend fun aujourdhui(): JSONObject = withContext(Dispatchers.IO) {
        appel("GET", "/aujourdhui")
    }

    suspend fun taches(filtre: String = "ouvertes"): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/taches?filtre=$filtre").optJSONArray("data") ?: JSONArray()
    }

    suspend fun creerTache(titre: String, pole: String = "cabinet", priorite: String = "normale"): JSONObject =
        withContext(Dispatchers.IO) {
            val corps = JSONObject()
                .put("titre", titre.trim())
                .put("pole", pole)
                .put("priorite", priorite)
            appel("POST", "/taches", corps)
        }

    suspend fun basculerTache(id: Int): JSONObject = withContext(Dispatchers.IO) {
        appel("POST", "/taches/$id/basculer", JSONObject())
    }

    suspend fun agenda(): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/agenda").optJSONArray("data") ?: JSONArray()
    }

    suspend fun tresorerie(): JSONObject = withContext(Dispatchers.IO) {
        appel("GET", "/tresorerie")
    }

    suspend fun tiers(): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/tiers").optJSONArray("data") ?: JSONArray()
    }

    suspend fun rapports(): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/rapports").optJSONArray("data") ?: JSONArray()
    }

    suspend fun missions(): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/missions").optJSONArray("data") ?: JSONArray()
    }

    suspend fun notifications(): JSONArray = withContext(Dispatchers.IO) {
        appel("GET", "/notifications").optJSONArray("data") ?: JSONArray()
    }

    suspend fun toutMarquerLu(): Unit = withContext(Dispatchers.IO) {
        appel("POST", "/notifications/tout-lu", JSONObject())
    }

    suspend fun parlerADonald(texte: String, conversationId: Int? = null): JSONObject =
        withContext(Dispatchers.IO) {
            val corps = JSONObject().put("texte", texte.trim())
            if (conversationId != null) corps.put("conversation_id", conversationId)
            appel("POST", "/donalde", corps)
        }

    private fun enregistrerSession(rep: JSONObject) {
        session.jeton = rep.getString("jeton")
        session.nomUtilisateur = rep.optJSONObject("utilisateur")?.optString("name") ?: "Propriétaire"
    }

    private fun appel(
        methode: String,
        chemin: String,
        corps: JSONObject? = null,
        avecJeton: Boolean = true,
    ): JSONObject {
        val url = "${session.urlBase}$chemin"
        val builder = Request.Builder()
            .url(url)
            .header("Accept", "application/json")

        if (avecJeton) {
            val token = session.jeton ?: throw ApiException(401, "Session expirée")
            builder.header("Authorization", "Bearer $token")
        }

        val body = corps?.toString()?.toRequestBody(jsonType)
        when (methode) {
            "GET" -> builder.get()
            "POST" -> builder.post(body ?: "{}".toRequestBody(jsonType))
            "PUT" -> builder.put(body ?: "{}".toRequestBody(jsonType))
            "DELETE" -> builder.delete(body)
        }

        http.newCall(builder.build()).execute().use { response ->
            val texte = response.body?.string().orEmpty()
            val obj = runCatching { JSONObject(texte) }.getOrElse { JSONObject() }

            if (response.code == 401 && avecJeton) {
                session.vider()
                throw ApiException(401, "Session expirée, veuillez vous reconnecter.")
            }
            if (!response.isSuccessful) {
                val msg = obj.optString("message").ifBlank { "Erreur serveur (${response.code})" }
                throw ApiException(response.code, msg)
            }
            return obj
        }
    }
}
