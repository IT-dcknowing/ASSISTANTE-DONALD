package com.dcknowing.donald.ui.ecrans

import android.speech.tts.TextToSpeech
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import java.util.Calendar
import java.util.Locale
import kotlin.math.sin

/**
 * Écran d'accueil animé Concept 2 (Champagne & Onde fluide, sans « IA »)
 * avec écriture lettre par lettre de « Donald » et message vocal selon l'heure.
 */
@Composable
fun EcranBienvenue(visible: Boolean, surFin: () -> Unit) {
    val contexte = LocalContext.current
    val motComplet = "Donald"
    var lettresAffichees by remember { mutableIntStateOf(0) }

    val salutation = remember {
        val heure = Calendar.getInstance().get(Calendar.HOUR_OF_DAY)
        when {
            heure < 12 -> "Bonjour Constant · Prêt pour votre journée ?"
            heure < 18 -> "Bon après-midi Constant · Prêt à avancer ?"
            else -> "Bonsoir Constant · Bilan du soir prêt"
        }
    }

    // Lecture vocale de bienvenue dès l'ouverture.
    DisposableEffect(Unit) {
        var tts: TextToSpeech? = null
        tts = TextToSpeech(contexte) { statut ->
            if (statut == TextToSpeech.SUCCESS) {
                tts?.language = Locale.FRENCH
                tts?.speak(salutation.replace(" · ", ", "), TextToSpeech.QUEUE_FLUSH, null, "donald_bienvenue")
            }
        }
        onDispose {
            tts?.stop()
            tts?.shutdown()
        }
    }

    // Écriture lettre par lettre puis transition fluide vers l'application.
    LaunchedEffect(Unit) {
        for (i in 1..motComplet.length) {
            delay(170)
            lettresAffichees = i
        }
        delay(1700)
        surFin()
    }

    val transition = rememberInfiniteTransition(label = "onde_donald")
    val phase by transition.animateFloat(
        initialValue = 0f,
        targetValue = (2f * Math.PI).toFloat(),
        animationSpec = infiniteRepeatable(tween(1800, easing = LinearEasing), RepeatMode.Restart),
        label = "phase",
    )

    AnimatedVisibility(visible = visible, exit = fadeOut(tween(500))) {
        Box(
            modifier = Modifier
                .fillMaxSize()
                .background(Color(0xFFFAF8F2)),
        ) {
            // Trame de points champagne discrète
            Canvas(modifier = Modifier.fillMaxSize()) {
                val pas = 36.dp.toPx()
                var x = pas / 2f
                while (x < size.width) {
                    var y = pas / 2f
                    while (y < size.height) {
                        drawCircle(Color(0x18B8860B), radius = 1.2.dp.toPx(), center = Offset(x, y))
                        y += pas
                    }
                    x += pas
                }
            }

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(horizontal = 28.dp, vertical = 48.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center,
            ) {
                Spacer(Modifier.weight(1f))

                // « Donald » écrit lettre par lettre avec dégradé or/noir
                Text(
                    text = motComplet.take(lettresAffichees),
                    style = TextStyle(
                        fontSize = 62.sp,
                        fontFamily = FontFamily.Serif,
                        fontStyle = FontStyle.Italic,
                        fontWeight = FontWeight.Bold,
                        brush = Brush.linearGradient(
                            colors = listOf(Color(0xFF141414), Color(0xFFB8860B), Color(0xFFFFD700)),
                        ),
                    ),
                )

                Spacer(Modifier.height(14.dp))

                // Onde vocale dorée multi-couches
                Canvas(modifier = Modifier.fillMaxWidth(0.75f).height(46.dp)) {
                    val centreY = size.height / 2f
                    listOf(
                        Triple(1.0f, 14.dp.toPx(), Color(0xFFFFD700)),
                        Triple(1.5f, 9.dp.toPx(), Color(0x88D4AF37)),
                        Triple(0.7f, 6.dp.toPx(), Color(0x44B8860B)),
                    ).forEach { (freq, amp, couleur) ->
                        val chemin = Path()
                        var x = 0f
                        while (x <= size.width) {
                            val norm = x / size.width
                            val env = sin(norm * Math.PI).toFloat()
                            val y = centreY + sin(norm * 10f * freq + phase) * amp * env
                            if (x == 0f) chemin.moveTo(x, y) else chemin.lineTo(x, y)
                            x += 4f
                        }
                        drawPath(chemin, color = couleur, style = Stroke(width = 2.4.dp.toPx()))
                    }
                }

                Spacer(Modifier.height(16.dp))

                Text(
                    text = "Assistante Générale · Cabinet DC-KNOWING",
                    fontSize = 13.sp,
                    color = Color(0xFF5A554A),
                    letterSpacing = 0.6.sp,
                )

                Spacer(Modifier.weight(1f))

                // Pilule de bienvenue en bas
                Row(
                    modifier = Modifier
                        .background(Color.White, RoundedCornerShape(999.dp))
                        .border(1.dp, Color(0xFFE7DFC8), RoundedCornerShape(999.dp))
                        .padding(horizontal = 18.dp, vertical = 10.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    Box(modifier = Modifier.size(9.dp).background(Color(0xFFFFD700), CircleShape))
                    Text(
                        text = salutation,
                        fontSize = 13.sp,
                        fontWeight = FontWeight.Medium,
                        color = Color(0xFF141414),
                    )
                }
            }
        }
    }
}
