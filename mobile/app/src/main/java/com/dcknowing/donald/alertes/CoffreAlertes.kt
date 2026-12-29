package com.dcknowing.donald.alertes

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import org.json.JSONObject
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * État des alertes (jeton compris), chiffré avec une clé qui ne quitte pas le
 * coffre matériel du téléphone.
 */
object CoffreAlertes {
    private const val FICHIER = "donald_alertes"
    private const val CLE = "donald_alertes_v1"
    private const val MAGASIN = "AndroidKeyStore"
    private const val METHODE = "AES/GCM/NoPadding"

    @Synchronized
    fun lire(contexte: Context): EtatAlertes {
        val range = preferences(contexte).getString("etat", null) ?: return EtatAlertes()
        return runCatching {
            val octets = Base64.decode(range, Base64.NO_WRAP)
            val chiffreur = Cipher.getInstance(METHODE)
            chiffreur.init(Cipher.DECRYPT_MODE, cle(), GCMParameterSpec(128, octets, 0, 12))
            EtatAlertes(JSONObject(String(chiffreur.doFinal(octets, 12, octets.size - 12), Charsets.UTF_8)))
        }.getOrElse { EtatAlertes() }
    }

    /** Lecture, modification et écriture d'un seul tenant : relève et rappel peuvent tomber en même temps. */
    @Synchronized
    fun <T> modifier(contexte: Context, action: (EtatAlertes) -> T): T {
        val etat = lire(contexte)
        val resultat = action(etat)
        val chiffreur = Cipher.getInstance(METHODE)
        chiffreur.init(Cipher.ENCRYPT_MODE, cle())
        val octets = chiffreur.iv + chiffreur.doFinal(etat.toString().toByteArray(Charsets.UTF_8))
        preferences(contexte).edit().putString("etat", Base64.encodeToString(octets, Base64.NO_WRAP)).commit()
        return resultat
    }

    private fun preferences(contexte: Context) = contexte.getSharedPreferences(FICHIER, Context.MODE_PRIVATE)

    private fun cle(): SecretKey {
        val magasin = KeyStore.getInstance(MAGASIN).apply { load(null) }
        (magasin.getKey(CLE, null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, MAGASIN).apply {
            init(
                KeyGenParameterSpec.Builder(CLE, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                    .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                    .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                    .setKeySize(256)
                    .build(),
            )
        }.generateKey()
    }
}
