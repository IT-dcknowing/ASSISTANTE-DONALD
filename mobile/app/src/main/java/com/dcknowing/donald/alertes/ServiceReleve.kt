package com.dcknowing.donald.alertes

import android.app.job.JobParameters
import android.app.job.JobService
import kotlin.concurrent.thread

/** Relève lancée par le téléphone, que l'application soit ouverte ou non. */
class ServiceReleve : JobService() {
    override fun onStartJob(parametres: JobParameters): Boolean {
        thread(name = "releve-alertes") {
            val abouti = runCatching { Alertes.relever(applicationContext) }.getOrDefault(false)
            jobFinished(parametres, !abouti)
        }
        return true
    }

    /** Interrompue par le téléphone (réseau perdu) : à refaire. */
    override fun onStopJob(parametres: JobParameters): Boolean = true
}
