package com.dcknowing.donald.alertes

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Heure d'un rappel venue, ou téléphone redémarré (l'horloge oublie alors tout). */
class RecepteurAlertes : BroadcastReceiver() {
    override fun onReceive(contexte: Context, intention: Intent) {
        when (intention.action) {
            Alertes.ACTION_RAPPEL -> {
                intention.getStringExtra(Alertes.EXTRA_CLE)?.let { Alertes.faireSonner(contexte, it) }
                Alertes.releverBientot(contexte)
            }
            Alertes.ACTION_ESSAI -> Alertes.montrerEssai(contexte)
            Intent.ACTION_BOOT_COMPLETED, Intent.ACTION_MY_PACKAGE_REPLACED -> {
                Alertes.programmer(contexte)
                Alertes.planifierReleve(contexte)
            }
        }
    }
}
