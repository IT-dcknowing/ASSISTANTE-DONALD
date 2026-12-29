package com.dcknowing.donald.ui.ecrans

import android.os.Build
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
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
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.dcknowing.donald.data.ClientApiDonald
import com.dcknowing.donald.data.CoffreSession
import com.dcknowing.donald.ui.theme.Blanc
import com.dcknowing.donald.ui.theme.FondDonald
import com.dcknowing.donald.ui.theme.GrisTexte
import com.dcknowing.donald.ui.theme.NoirDonald
import com.dcknowing.donald.ui.theme.OrDonald
import com.dcknowing.donald.ui.theme.OrDoux
import com.dcknowing.donald.ui.theme.RougeFeu
import com.dcknowing.donald.ui.theme.TraitDoux
import kotlinx.coroutines.launch

@Composable
fun EcranConnexion(
    session: CoffreSession,
    api: ClientApiDonald,
    surConnexionReussie: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var email by remember { mutableStateOf("") }
    var motDePasse by remember { mutableStateOf("") }
    var motDePasseVisible by remember { mutableStateOf(false) }
    var code2fa by remember { mutableStateOf("") }
    var defi by remember { mutableStateOf<String?>(null) }
    var urlServeur by remember { mutableStateOf(session.urlBase) }
    var montrerServeur by remember { mutableStateOf(false) }
    var enCours by remember { mutableStateOf(false) }
    var erreur by remember { mutableStateOf<String?>(null) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(FondDonald)
            .verticalScroll(rememberScrollState())
            .padding(24.dp),
        verticalArrangement = Arrangement.Center,
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        // En-tête Donalde : pastille noire + D or + signature cabinet
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier.fillMaxWidth(),
        ) {
            Box(
                modifier = Modifier
                    .size(54.dp)
                    .clip(RoundedCornerShape(16.dp))
                    .background(NoirDonald),
                contentAlignment = Alignment.Center,
            ) {
                Text("D", color = OrDonald, fontSize = 28.sp, fontWeight = FontWeight.ExtraBold)
            }
            Column {
                Text("Donalde", fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = NoirDonald)
                Text("Assistante générale IA · DC-KNOWING", fontSize = 13.sp, color = GrisTexte)
            }
        }

        Spacer(Modifier.height(14.dp))
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(4.dp)
                .clip(RoundedCornerShape(99.dp))
                .background(OrDonald),
        )
        Spacer(Modifier.height(22.dp))

        Card(
            colors = CardDefaults.cardColors(containerColor = Blanc),
            shape = RoundedCornerShape(22.dp),
            border = BorderStroke(1.dp, TraitDoux),
            elevation = CardDefaults.cardElevation(defaultElevation = 0.dp),
            modifier = Modifier.fillMaxWidth(),
        ) {
            Column(modifier = Modifier.padding(22.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                Text(
                    text = if (defi == null) "Connexion à votre espace" else "Double authentification",
                    fontSize = 18.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = NoirDonald,
                )

                val champCouleurs = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = NoirDonald,
                    unfocusedBorderColor = TraitDoux,
                    focusedLabelColor = NoirDonald,
                )

                if (defi == null) {
                    OutlinedTextField(
                        value = email,
                        onValueChange = { email = it },
                        label = { Text("Adresse e-mail") },
                        singleLine = true,
                        colors = champCouleurs,
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    OutlinedTextField(
                        value = motDePasse,
                        onValueChange = { motDePasse = it },
                        label = { Text("Mot de passe") },
                        visualTransformation = if (motDePasseVisible) VisualTransformation.None else PasswordVisualTransformation(),
                        trailingIcon = {
                            IconButton(onClick = { motDePasseVisible = !motDePasseVisible }) {
                                Icon(
                                    if (motDePasseVisible) Icons.Default.VisibilityOff else Icons.Default.Visibility,
                                    contentDescription = "Afficher / masquer",
                                )
                            }
                        },
                        singleLine = true,
                        colors = champCouleurs,
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                } else {
                    Text(
                        text = "Saisissez le code à 6 chiffres de votre application d’authentification.",
                        fontSize = 13.sp,
                        color = GrisTexte,
                    )
                    OutlinedTextField(
                        value = code2fa,
                        onValueChange = { code2fa = it },
                        label = { Text("Code 2FA") },
                        singleLine = true,
                        colors = champCouleurs,
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }

                if (montrerServeur) {
                    OutlinedTextField(
                        value = urlServeur,
                        onValueChange = { urlServeur = it },
                        label = { Text("Adresse API du serveur") },
                        singleLine = true,
                        colors = champCouleurs,
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }

                erreur?.let {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(10.dp))
                            .background(OrDoux)
                            .padding(10.dp),
                    ) {
                        Text(text = it, color = RougeFeu, fontSize = 13.sp, fontWeight = FontWeight.Medium)
                    }
                }

                Button(
                    onClick = {
                        enCours = true
                        erreur = null
                        session.urlBase = urlServeur
                        scope.launch {
                            runCatching {
                                val d = defi
                                if (d == null) {
                                    val appareil = "${Build.MANUFACTURER} ${Build.MODEL}".take(90)
                                    val rep = api.connexion(email, motDePasse, appareil)
                                    if (rep.doubleAuthRequise) {
                                        defi = rep.defi
                                    } else {
                                        surConnexionReussie()
                                    }
                                } else {
                                    api.doubleAuth(d, code2fa)
                                    surConnexionReussie()
                                }
                            }.onFailure { e ->
                                erreur = e.message ?: "Connexion impossible"
                            }
                            enCours = false
                        }
                    },
                    enabled = !enCours,
                    colors = ButtonDefaults.buttonColors(containerColor = OrDonald, contentColor = NoirDonald),
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                ) {
                    if (enCours) {
                        CircularProgressIndicator(strokeWidth = 2.dp, color = NoirDonald, modifier = Modifier.size(22.dp))
                    } else {
                        Text(if (defi == null) "Se connecter" else "Valider le code", fontWeight = FontWeight.ExtraBold, fontSize = 15.sp)
                    }
                }

                TextButton(onClick = { montrerServeur = !montrerServeur }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text(if (montrerServeur) "Masquer l’adresse serveur" else "Régler l’adresse serveur", color = GrisTexte, fontSize = 12.sp)
                }
            }
        }

        Spacer(Modifier.height(16.dp))
        Text("Elle propose, vous validez.", fontSize = 12.sp, color = GrisTexte, fontWeight = FontWeight.Medium)
    }
}
