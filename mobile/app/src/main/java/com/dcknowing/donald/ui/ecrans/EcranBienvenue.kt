package com.dcknowing.donald.ui.ecrans

import android.media.AudioAttributes
import android.media.MediaPlayer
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
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.dcknowing.donald.R
import kotlinx.coroutines.delay
import java.util.Calendar
import java.util.Locale
import kotlin.math.abs
import kotlin.math.pow
import kotlin.math.sin

private val PoliceCalligraphiqueDonald = FontFamily(
    Font(R.font.donald_script, FontWeight.Bold),
)

/**
 * Écran d'accueil animé Concept 2 (Champagne & Onde fluide, sans « IA »)
 * identique à la maquette validée, avec écriture calligraphique lettre par lettre
 * et voix clonée ElevenLabs de bienvenue.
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
            heure < 18 -> "Bon après-midi Constant · Prêt pour votre après-midi ?"
            else -> "Bonsoir Constant · Prêt pour votre soirée ?"
        }
    }

    // Lecture de la vraie voix clonée depuis le serveur (repli TTS uniquement hors ligne).
    DisposableEffect(Unit) {
        var player: MediaPlayer? = null
        var tts: TextToSpeech? = null
        var actif = true

        val fallbackTts = {
            if (actif) {
                tts = TextToSpeech(contexte) { statut ->
                    if (actif && statut == TextToSpeech.SUCCESS) {
                        tts?.language = Locale.FRENCH
                        tts?.speak("Donald, bienvenue Constant.", TextToSpeech.QUEUE_FLUSH, null, "donald_bienvenue")
                    }
                }
            }
        }

        runCatching {
            player = MediaPlayer().apply {
                setAudioAttributes(
                    AudioAttributes.Builder()
                        .setContentType(AudioAttributes.CONTENT_TYPE_SPEECH)
                        .setUsage(AudioAttributes.USAGE_ASSISTANT)
                        .build(),
                )
                setDataSource("https://donald.dc-knowing.com/passerelle/v1/voix/bienvenue")
                setOnPreparedListener { mp -> if (actif) mp.start() }
                setOnErrorListener { _, _, _ ->
                    fallbackTts()
                    true
                }
                prepareAsync()
            }
        }.onFailure {
            fallbackTts()
        }

        onDispose {
            actif = false
            runCatching { player?.release() }
            runCatching {
                tts?.stop()
                tts?.shutdown()
            }
        }
    }

    // Écriture fluide lettre par lettre puis pause pour écouter la voix clonée.
    LaunchedEffect(Unit) {
        for (i in 1..motComplet.length) {
            delay(220)
            lettresAffichees = i
        }
        delay(2700)
        surFin()
    }

    val transition = rememberInfiniteTransition(label = "onde_donald")
    val phase by transition.animateFloat(
        initialValue = 0f,
        targetValue = (2f * Math.PI).toFloat(),
        animationSpec = infiniteRepeatable(tween(2200, easing = LinearEasing), RepeatMode.Restart),
        label = "phase",
    )

    AnimatedVisibility(visible = visible, exit = fadeOut(tween(600))) {
        Box(
            modifier = Modifier
                .fillMaxSize()
                .background(
                    Brush.verticalGradient(
                        colors = listOf(Color(0xFFFCFBF7), Color(0xFFFAF6EB), Color(0xFFF6EED9)),
                    ),
                ),
        ) {
            // Grille de points champagne + halo radial doré central + paillettes dorées
            Canvas(modifier = Modifier.fillMaxSize()) {
                val pas = 22.dp.toPx()
                var x = pas / 2f
                while (x < size.width) {
                    var y = pas / 2f
                    while (y < size.height) {
                        drawCircle(Color(0x18B8860B), radius = 1.1.dp.toPx(), center = Offset(x, y))
                        y += pas
                    }
                    x += pas
                }

                drawCircle(
                    brush = Brush.radialGradient(
                        colors = listOf(
                            Color(0x42FFE699),
                            Color(0x1FFFD700),
                            Color.Transparent,
                        ),
                        center = Offset(size.width / 2f, size.height * 0.45f),
                        radius = size.width * 0.68f,
                    ),
                    center = Offset(size.width / 2f, size.height * 0.45f),
                    radius = size.width * 0.68f,
                )

                // Paillettes dorées autour de la fin du mot une fois tracé
                if (lettresAffichees >= motComplet.length) {
                    val cx = size.width * 0.72f
                    val cy = size.height * 0.42f
                    listOf(
                        Offset(cx + 12.dp.toPx(), cy - 18.dp.toPx()) to 2.0.dp.toPx(),
                        Offset(cx + 26.dp.toPx(), cy - 4.dp.toPx()) to 1.4.dp.toPx(),
                        Offset(cx + 4.dp.toPx(), cy + 16.dp.toPx()) to 1.6.dp.toPx(),
                        Offset(cx + 34.dp.toPx(), cy + 10.dp.toPx()) to 1.2.dp.toPx(),
                        Offset(cx - 10.dp.toPx(), cy + 22.dp.toPx()) to 1.3.dp.toPx(),
                    ).forEach { (pt, r) ->
                        drawCircle(Color(0x99D4AF37), radius = r, center = pt)
                    }
                }
            }

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(horizontal = 24.dp, vertical = 44.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center,
            ) {
                Spacer(Modifier.weight(1f))

                Text(
                    text = motComplet.take(lettresAffichees),
                    style = TextStyle(
                        fontSize = 84.sp,
                        fontFamily = PoliceCalligraphiqueDonald,
                        fontWeight = FontWeight.Bold,
                        brush = Brush.horizontalGradient(
                            colors = listOf(
                                Color(0xFF141414),
                                Color(0xFF1C1810),
                                Color(0xFF9E740C),
                                Color(0xFFD4AF37),
                                Color(0xFFF3CF55),
                            ),
                        ),
                    ),
                )

                Spacer(Modifier.height(10.dp))

                // Onde fluide dorée symétrique (ruban rempli + filets lumineux)
                Canvas(modifier = Modifier.fillMaxWidth(0.84f).height(56.dp)) {
                    val centreY = size.height / 2f
                    val couches = listOf(
                        Triple(1.0f, 20.dp.toPx(), Color(0x2EF5D061) to Color(0xAAFFF0B3)),
                        Triple(1.45f, 13.dp.toPx(), Color(0x38D4AF37) to Color(0xCCE5B83B)),
                        Triple(0.75f, 8.dp.toPx(), Color(0x28B8860B) to Color(0x88D4AF37)),
                    )
                    val pasX = 4f
                    couches.forEachIndexed { idx, (freq, ampMax, couleurs) ->
                        val cheminHaut = Path()
                        val cheminBas = Path()
                        val cheminRempli = Path()
                        val pointsBas = ArrayList<Offset>()
                        var x = 0f
                        var premier = true
                        while (x <= size.width) {
                            val norm = x / size.width
                            val env = sin(norm * Math.PI).toFloat().coerceAtLeast(0f).pow(1.65f)
                            val mod = 0.55f + 0.45f * abs(sin(norm * 7.5f * freq + phase + idx * 0.9f))
                            val dy = env * ampMax * mod
                            val yH = centreY - dy
                            val yB = centreY + dy
                            if (premier) {
                                cheminHaut.moveTo(x, yH)
                                cheminRempli.moveTo(x, yH)
                                premier = false
                            } else {
                                cheminHaut.lineTo(x, yH)
                                cheminRempli.lineTo(x, yH)
                            }
                            pointsBas.add(Offset(x, yB))
                            x += pasX
                        }
                        for (i in pointsBas.indices.reversed()) {
                            val pt = pointsBas[i]
                            cheminRempli.lineTo(pt.x, pt.y)
                            if (i == pointsBas.lastIndex) cheminBas.moveTo(pt.x, pt.y) else cheminBas.lineTo(pt.x, pt.y)
                        }
                        cheminRempli.close()

                        drawPath(cheminRempli, color = couleurs.first)
                        drawPath(cheminHaut, color = couleurs.second, style = Stroke(width = 1.4.dp.toPx()))
                        drawPath(cheminBas, color = couleurs.second, style = Stroke(width = 1.4.dp.toPx()))
                    }
                }

                Spacer(Modifier.height(16.dp))

                Text(
                    text = "Assistante Générale · Cabinet DC-KNOWING",
                    fontSize = 13.sp,
                    color = Color(0xFF4A4438),
                    letterSpacing = 0.3.sp,
                )

                Spacer(Modifier.weight(1f))

                Row(
                    modifier = Modifier
                        .shadow(8.dp, RoundedCornerShape(999.dp), ambientColor = Color(0x28B8860B), spotColor = Color(0x28B8860B))
                        .background(Color(0xFFFDFBF4), RoundedCornerShape(999.dp))
                        .border(1.dp, Color(0xFFE5D7B2), RoundedCornerShape(999.dp))
                        .padding(horizontal = 20.dp, vertical = 11.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    Box(
                        modifier = Modifier
                            .size(12.dp)
                            .background(Color(0x38FFD700), CircleShape),
                        contentAlignment = Alignment.Center,
                    ) {
                        Box(modifier = Modifier.size(7.dp).background(Color(0xFFF0BE2A), CircleShape))
                    }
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
