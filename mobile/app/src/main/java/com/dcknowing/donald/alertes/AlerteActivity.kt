package com.dcknowing.donald.alertes

import android.app.KeyguardManager
import android.content.Context
import android.content.Intent
import android.graphics.Color as CouleurAndroid
import android.os.Build
import android.os.Bundle
import android.view.WindowManager
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.dcknowing.donald.R
import com.dcknowing.donald.ui.theme.GrisTexte
import com.dcknowing.donald.ui.theme.NoirDonald
import com.dcknowing.donald.ui.theme.OrDonald
import com.dcknowing.donald.ui.theme.ThemeDonald

/**
 * Donalde interpelle : une alerte importante occupe tout l'écran, même
 * verrouillé. Tant que le téléphone est verrouillé, seule la phrase discrète
 * est montrée. Plusieurs alertes se lisent l'une après l'autre.
 */
class AlerteActivity : ComponentActivity() {
    private val alertes = mutableStateListOf<Alerte>()
    private var verrouille by mutableStateOf(true)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
            setShowWhenLocked(true)
            setTurnScreenOn(true)
        } else {
            @Suppress("DEPRECATION")
            window.addFlags(WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED or WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON)
        }
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.light(CouleurAndroid.TRANSPARENT, CouleurAndroid.TRANSPARENT),
            navigationBarStyle = SystemBarStyle.light(CouleurAndroid.TRANSPARENT, CouleurAndroid.TRANSPARENT),
        )
        recevoir(intent)

        setContent {
            ThemeDonald {
                alertes.firstOrNull()?.let { alerte ->
                    EcranAlerte(
                        alerte = alerte,
                        verrouille = verrouille,
                        suivantes = alertes.size - 1,
                        surOuvrir = { ouvrir(alerte) },
                        surVu = { classer(alerte) },
                    )
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        recevoir(intent)
    }

    override fun onResume() {
        super.onResume()
        relireVerrou()
    }

    /** Déverrouillage par empreinte pendant que l'alerte est affichée. */
    override fun onWindowFocusChanged(hasFocus: Boolean) {
        super.onWindowFocusChanged(hasFocus)
        relireVerrou()
    }

    private fun relireVerrou() {
        verrouille = getSystemService(KeyguardManager::class.java).isDeviceLocked
    }

    private fun recevoir(intention: Intent) {
        val alerte = lire(intention)
        if (alerte == null) {
            if (alertes.isEmpty()) finish()
            return
        }
        alertes.removeAll { it.cle == alerte.cle }
        alertes.add(0, alerte)
    }

    /** Le téléphone demande d'abord son code : la page de Donalde n'est jamais montrée verrouillée. */
    private fun ouvrir(alerte: Alerte) {
        val gardien = getSystemService(KeyguardManager::class.java)
        if (!gardien.isKeyguardLocked) {
            montrerPage(alerte)
            return
        }
        gardien.requestDismissKeyguard(
            this,
            object : KeyguardManager.KeyguardDismissCallback() {
                override fun onDismissSucceeded() = montrerPage(alerte)
            },
        )
    }

    private fun montrerPage(alerte: Alerte) {
        Alertes.retirer(this, alerte.cle)
        startActivity(Alertes.intentionOuvrir(this, alerte.cle, alerte.lien))
        finishAndRemoveTask()
    }

    private fun classer(alerte: Alerte) {
        Alertes.retirer(this, alerte.cle)
        alertes.remove(alerte)
        if (alertes.isEmpty()) finishAndRemoveTask()
    }

    companion object {
        private const val TITRE = "titre"
        private const val TEXTE = "texte"
        private const val DISCRET = "discret"

        fun intention(contexte: Context, alerte: Alerte): Intent = Intent(contexte, AlerteActivity::class.java)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            .putExtra(Alertes.EXTRA_CLE, alerte.cle)
            .putExtra(Alertes.EXTRA_LIEN, alerte.lien)
            .putExtra(TITRE, alerte.titre)
            .putExtra(TEXTE, alerte.texte)
            .putExtra(DISCRET, alerte.discret)

        private fun lire(intention: Intent): Alerte? {
            val cle = intention.getStringExtra(Alertes.EXTRA_CLE) ?: return null
            return Alerte(
                cle = cle,
                titre = intention.getStringExtra(TITRE).orEmpty(),
                texte = intention.getStringExtra(TEXTE).orEmpty(),
                discret = intention.getStringExtra(DISCRET).orEmpty(),
                lien = intention.getStringExtra(Alertes.EXTRA_LIEN) ?: "/",
                urgente = true,
                silencieuse = false,
            )
        }
    }
}

@Composable
private fun EcranAlerte(alerte: Alerte, verrouille: Boolean, suivantes: Int, surOuvrir: () -> Unit, surVu: () -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Brush.verticalGradient(colors = listOf(Color(0xFFFCFBF7), Color(0xFFFAF6EB), Color(0xFFF6EED9))))
            .safeDrawingPadding(),
        contentAlignment = Alignment.Center,
    ) {
        Column(
            modifier = Modifier.fillMaxSize().widthIn(max = 520.dp).padding(horizontal = 24.dp, vertical = 28.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Column(
                modifier = Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center,
            ) {
                Image(painter = painterResource(R.drawable.portrait_alerte), contentDescription = null, modifier = Modifier.size(128.dp))
                Spacer(Modifier.height(18.dp))
                Text("Donalde vous prévient", color = GrisTexte, fontSize = 15.sp, fontWeight = FontWeight.Medium)
                Spacer(Modifier.height(10.dp))
                Text(
                    text = if (verrouille) alerte.discret else alerte.titre,
                    color = NoirDonald,
                    fontSize = 28.sp,
                    lineHeight = 34.sp,
                    fontWeight = FontWeight.ExtraBold,
                    textAlign = TextAlign.Center,
                )
                val detail = if (verrouille) "Déverrouillez pour voir le détail." else alerte.texte
                if (detail.isNotBlank()) {
                    Spacer(Modifier.height(14.dp))
                    Text(detail, color = NoirDonald, fontSize = 17.sp, lineHeight = 25.sp, textAlign = TextAlign.Center)
                }
                if (suivantes > 0) {
                    Spacer(Modifier.height(18.dp))
                    Text(if (suivantes == 1) "Une autre alerte ensuite" else "$suivantes autres alertes ensuite", color = GrisTexte, fontSize = 14.sp)
                }
            }
            Spacer(Modifier.height(20.dp))
            Button(
                onClick = surOuvrir,
                colors = ButtonDefaults.buttonColors(containerColor = OrDonald, contentColor = NoirDonald),
                shape = RoundedCornerShape(16.dp),
                modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp),
            ) { Text("Ouvrir", fontSize = 17.sp, fontWeight = FontWeight.Bold) }
            Spacer(Modifier.height(10.dp))
            OutlinedButton(
                onClick = surVu,
                border = BorderStroke(1.5.dp, NoirDonald),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = NoirDonald),
                shape = RoundedCornerShape(16.dp),
                modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp),
            ) { Text("J’ai vu", fontSize = 17.sp, fontWeight = FontWeight.Bold) }
        }
    }
}
