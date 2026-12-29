package com.dcknowing.donald.alertes

import android.app.AlarmManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.job.JobInfo
import android.app.job.JobScheduler
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import com.dcknowing.donald.MainActivity
import com.dcknowing.donald.R
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.time.OffsetDateTime

/**
 * Alertes de Donalde sur le téléphone, application fermée et sans compte Google :
 * une relève toutes les 15 minutes, et les rendez-vous programmés d'avance dans
 * l'horloge du téléphone, qui sonnent à l'heure même sans réseau.
 */
object Alertes {
    const val ACTION_RAPPEL = "com.dcknowing.donald.RAPPEL"
    const val EXTRA_CLE = "cle"
    const val EXTRA_LIEN = "lien"

    private const val RELEVE_REGULIERE = 4101
    private const val RELEVE_IMMEDIATE = 4102
    private const val QUINZE_MINUTES = 15 * 60 * 1000L

    private const val CANAL_URGENT = "urgent"
    private const val CANAL_INFO = "information"
    private const val CANAL_NUIT = "nuit"

    private val CHEMIN_VALIDE = Regex("^/[A-Za-z0-9/_-]{1,120}$")

    fun actives(contexte: Context): Boolean =
        CoffreAlertes.lire(contexte).jeton != null && gestionnaire(contexte).areNotificationsEnabled()

    fun aProposer(contexte: Context): Boolean = CoffreAlertes.lire(contexte).let { it.jeton == null && !it.proposee }

    fun activer(contexte: Context, jeton: String, chemin: String) {
        CoffreAlertes.modifier(contexte) {
            it.oublier()
            it.jeton = jeton
            it.chemin = if (CHEMIN_VALIDE.matches(chemin)) chemin else EtatAlertes.CHEMIN_DEFAUT
            it.proposee = true
        }
        creerCanaux(contexte)
        planifierReleve(contexte)
        releverBientot(contexte)
    }

    /** Relève régulière, conservée après un redémarrage du téléphone. */
    fun planifierReleve(contexte: Context) {
        if (CoffreAlertes.lire(contexte).jeton == null) return
        val planificateur = contexte.getSystemService(JobScheduler::class.java)
        if (planificateur.allPendingJobs.any { it.id == RELEVE_REGULIERE }) return
        planificateur.schedule(
            travail(contexte, RELEVE_REGULIERE).setPeriodic(QUINZE_MINUTES).setPersisted(true).build(),
        )
    }

    fun releverBientot(contexte: Context) {
        contexte.getSystemService(JobScheduler::class.java).schedule(travail(contexte, RELEVE_IMMEDIATE).build())
    }

    /**
     * Interroge le serveur, affiche les nouveautés et reprogramme les rappels.
     * À appeler hors du fil principal. Faux : à retenter.
     */
    fun relever(contexte: Context): Boolean {
        val etat = CoffreAlertes.lire(contexte)
        val jeton = etat.jeton ?: return true
        val requete = etat.depuis?.let { "?depuis=" + URLEncoder.encode(it, "UTF-8") }.orEmpty()

        val connexion = URL(MainActivity.URL_DONALD + etat.chemin + requete).openConnection() as HttpURLConnection
        try {
            connexion.connectTimeout = 15_000
            connexion.readTimeout = 20_000
            // Le jeton ne suit jamais une redirection vers une autre adresse.
            connexion.instanceFollowRedirects = false
            connexion.setRequestProperty("Authorization", "Bearer $jeton")
            connexion.setRequestProperty("Accept", "application/json")

            when (connexion.responseCode) {
                HttpURLConnection.HTTP_OK -> Unit
                HttpURLConnection.HTTP_UNAUTHORIZED -> {
                    desactiver(contexte)
                    return true
                }
                else -> return false
            }

            val reponse = JSONObject(connexion.inputStream.bufferedReader().use { it.readText() })
            val anciens = etat.rappels()
            val nouvelles = CoffreAlertes.modifier(contexte) { courant ->
                // Désactivé ou réactivé pendant la relève : cette réponse ne compte plus.
                if (courant.jeton != jeton) emptyList() else courant.recevoir(reponse, ::millisecondes)
            }
            programmer(contexte, anciens)
            nouvelles.forEach { afficher(contexte, it) }
            return true
        } catch (_: java.io.IOException) {
            return false
        } catch (_: org.json.JSONException) {
            return false
        } finally {
            connexion.disconnect()
        }
    }

    /** Met l'horloge du téléphone d'accord avec les rappels retenus. */
    fun programmer(contexte: Context, anciens: List<RappelProgramme> = emptyList()) {
        val horloge = contexte.getSystemService(AlarmManager::class.java)
        val rappels = CoffreAlertes.lire(contexte).rappels()
        val cles = rappels.map { it.alerte.cle }.toSet()
        anciens.filter { it.alerte.cle !in cles }.forEach { horloge.cancel(sonnerie(contexte, it.alerte.cle)) }

        val exacte = Build.VERSION.SDK_INT < Build.VERSION_CODES.S || horloge.canScheduleExactAlarms()
        rappels.filter { it.quandMs > System.currentTimeMillis() }.forEach { rappel ->
            val sonnerie = sonnerie(contexte, rappel.alerte.cle)
            if (exacte) {
                horloge.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, rappel.quandMs, sonnerie)
            } else {
                horloge.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, rappel.quandMs, sonnerie)
            }
        }
    }

    fun faireSonner(contexte: Context, cle: String) {
        CoffreAlertes.modifier(contexte) { it.faireSonner(cle) }?.let { afficher(contexte, it) }
    }

    private fun desactiver(contexte: Context) {
        val anciens = CoffreAlertes.lire(contexte).rappels()
        CoffreAlertes.modifier(contexte) { it.oublier() }
        programmer(contexte, anciens)
        contexte.getSystemService(JobScheduler::class.java).cancel(RELEVE_REGULIERE)
        afficher(
            contexte,
            Alerte("desactivees", "Alertes arrêtées sur ce téléphone", "Ouvrez Donalde, puis Notifications, pour les réactiver.", "Alertes arrêtées sur ce téléphone", "/alertes", urgente = false, silencieuse = false),
        )
    }

    private fun afficher(contexte: Context, alerte: Alerte) {
        creerCanaux(contexte)
        val canal = when {
            alerte.silencieuse -> CANAL_NUIT
            alerte.urgente -> CANAL_URGENT
            else -> CANAL_INFO
        }
        val ouvrir = PendingIntent.getActivity(
            contexte,
            alerte.cle.hashCode(),
            Intent(contexte, MainActivity::class.java)
                .setData(adresseInterne(alerte.cle))
                .putExtra(EXTRA_LIEN, alerte.lien)
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        val base = {
            Notification.Builder(contexte, canal)
                .setSmallIcon(R.drawable.ic_notification)
                .setColor(contexte.getColor(R.color.donald_noir))
                .setContentIntent(ouvrir)
                .setAutoCancel(true)
        }
        val discrete = base().setContentTitle(alerte.discret).setContentText("Déverrouillez pour voir le détail.").build()
        val complete = base()
            .setContentTitle(alerte.titre)
            .setContentText(alerte.texte)
            .setStyle(Notification.BigTextStyle().bigText(alerte.texte))
            .setCategory(if (alerte.urgente) Notification.CATEGORY_REMINDER else Notification.CATEGORY_MESSAGE)
            .setVisibility(Notification.VISIBILITY_PRIVATE)
            .setPublicVersion(discrete)
            .build()

        gestionnaire(contexte).notify(alerte.cle, 1, complete)
    }

    private fun creerCanaux(contexte: Context) {
        val prive = { canal: NotificationChannel -> canal.apply { lockscreenVisibility = Notification.VISIBILITY_PRIVATE } }
        gestionnaire(contexte).createNotificationChannels(
            listOf(
                prive(NotificationChannel(CANAL_URGENT, "Rendez-vous et urgences", NotificationManager.IMPORTANCE_HIGH)),
                prive(NotificationChannel(CANAL_INFO, "Briefings, rapports et relances", NotificationManager.IMPORTANCE_DEFAULT)),
                prive(NotificationChannel(CANAL_NUIT, "Heures sans son", NotificationManager.IMPORTANCE_LOW)),
            ),
        )
    }

    private fun travail(contexte: Context, numero: Int) =
        JobInfo.Builder(numero, ComponentName(contexte, ServiceReleve::class.java)).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)

    private fun sonnerie(contexte: Context, cle: String): PendingIntent = PendingIntent.getBroadcast(
        contexte,
        0,
        Intent(contexte, RecepteurAlertes::class.java).setAction(ACTION_RAPPEL).setData(adresseInterne(cle)).putExtra(EXTRA_CLE, cle),
        PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    /** Distingue deux intentions par leur clé ; n'est jamais ouverte comme une page. */
    private fun adresseInterne(cle: String): Uri = Uri.Builder().scheme("donalde").authority("alerte").appendPath(cle).build()

    private fun millisecondes(date: String): Long = OffsetDateTime.parse(date).toInstant().toEpochMilli()

    private fun gestionnaire(contexte: Context) = contexte.getSystemService(NotificationManager::class.java)
}
