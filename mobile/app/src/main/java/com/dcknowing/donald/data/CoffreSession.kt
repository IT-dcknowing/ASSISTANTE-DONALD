package com.dcknowing.donald.data

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey

/**
 * Stockage chiffré du jeton Bearer et de l'adresse du serveur Donalde.
 */
class CoffreSession(context: Context) {
    private val prefs: SharedPreferences = EncryptedSharedPreferences.create(
        context,
        "donald_session_v1",
        MasterKey.Builder(context).setKeyScheme(MasterKey.KeyScheme.AES256_GCM).build(),
        EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
        EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
    )

    var jeton: String?
        get() = prefs.getString("jeton", null)
        set(value) = prefs.edit().putString("jeton", value).apply()

    var nomUtilisateur: String?
        get() = prefs.getString("nom", null)
        set(value) = prefs.edit().putString("nom", value).apply()

    var urlBase: String
        get() = prefs.getString("url_base", URL_PROD_DEFAUT) ?: URL_PROD_DEFAUT
        set(value) = prefs.edit().putString("url_base", value.trim().trimEnd('/')).apply()

    fun estConnecte(): Boolean = !jeton.isNullOrBlank()

    fun vider() {
        prefs.edit().remove("jeton").remove("nom").apply()
    }

    companion object {
        const val URL_PROD_DEFAUT = "https://donald.dc-knowing.com/passerelle/v1"
    }
}
