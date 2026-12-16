package com.dcknowing.donald.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

val OrDonald = Color(0xFFFFD700)
val OrDoux = Color(0xFFFEF9E7)
val NoirDonald = Color(0xFF000000)
val FondDonald = Color(0xFFFAFAFA)
val Blanc = Color(0xFFFFFFFF)
val GrisTexte = Color(0xFF525252)
val TraitDoux = Color(0xFFE0E0E0)
val VertFeu = Color(0xFF16A34A)
val OrangeFeu = Color(0xFFD97706)
val RougeFeu = Color(0xFFDC2626)

private val PaletteDonald = lightColorScheme(
    primary = NoirDonald,
    onPrimary = Blanc,
    secondary = OrDonald,
    onSecondary = NoirDonald,
    secondaryContainer = OrDoux,
    onSecondaryContainer = NoirDonald,
    background = FondDonald,
    onBackground = NoirDonald,
    surface = Blanc,
    onSurface = NoirDonald,
    surfaceVariant = FondDonald,
    outline = TraitDoux,
)

@Composable
fun ThemeDonald(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = PaletteDonald, content = content)
}
