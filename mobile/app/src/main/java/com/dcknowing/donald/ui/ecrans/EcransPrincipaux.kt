package com.dcknowing.donald.ui.ecrans

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Mic
import androidx.compose.material.icons.filled.RadioButtonUnchecked
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.dcknowing.donald.data.ApiException
import com.dcknowing.donald.data.ClientApiDonald
import com.dcknowing.donald.ui.theme.Blanc
import com.dcknowing.donald.ui.theme.FondDonald
import com.dcknowing.donald.ui.theme.GrisTexte
import com.dcknowing.donald.ui.theme.NoirDonald
import com.dcknowing.donald.ui.theme.OrDonald
import com.dcknowing.donald.ui.theme.OrDoux
import com.dcknowing.donald.ui.theme.OrangeFeu
import com.dcknowing.donald.ui.theme.RougeFeu
import com.dcknowing.donald.ui.theme.TraitDoux
import com.dcknowing.donald.ui.theme.VertFeu
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

private fun JSONArray.objets(): List<JSONObject> =
    (0 until length()).mapNotNull { optJSONObject(it) }

@Composable
fun CarteDonald(modifier: Modifier = Modifier, fond: Color = Blanc, content: @Composable () -> Unit) {
    Card(
        colors = CardDefaults.cardColors(containerColor = fond),
        shape = RoundedCornerShape(18.dp),
        border = BorderStroke(1.dp, TraitDoux),
        elevation = CardDefaults.cardElevation(defaultElevation = 0.dp),
        modifier = modifier.fillMaxWidth(),
    ) { content() }
}

@Composable
fun Pilule(texte: String, actif: Boolean = false, fond: Color? = null, onClick: (() -> Unit)? = null) {
    val bg = fond ?: if (actif) OrDonald else Blanc
    val fg = NoirDonald
    val bord = if (actif && fond == null) NoirDonald else TraitDoux
    Surface(
        color = bg,
        contentColor = fg,
        shape = RoundedCornerShape(999.dp),
        border = BorderStroke(if (actif) 1.5.dp else 1.dp, bord),
        modifier = if (onClick != null) Modifier.clip(RoundedCornerShape(999.dp)).clickable { onClick() } else Modifier,
    ) {
        Text(
            text = texte,
            fontSize = 12.sp,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp),
        )
    }
}

@Composable
fun EcranAujourdhui(api: ClientApiDonald, allerVers: (Int) -> Unit, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var donnees by remember { mutableStateOf<JSONObject?>(null) }
    var chargement by remember { mutableStateOf(true) }
    var erreur by remember { mutableStateOf<String?>(null) }

    fun charger() {
        chargement = true
        erreur = null
        scope.launch {
            runCatching { api.aujourdhui() }
                .onSuccess { donnees = it }
                .onFailure { e ->
                    if (e is ApiException && e.code == 401) surExpire() else erreur = e.message
                }
            chargement = false
        }
    }

    LaunchedEffect(Unit) { charger() }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("TABLEAU DE BORD", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
                    Text(donnees?.optString("salutation") ?: "Bonjour", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
                    Text(donnees?.optString("date") ?: "", color = GrisTexte, fontSize = 13.sp)
                }
                IconButton(onClick = { charger() }) { Icon(Icons.Default.Refresh, contentDescription = "Actualiser") }
            }
        }

        if (chargement) {
            item { Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = NoirDonald) } }
        } else if (erreur != null) {
            item { CarteDonald(fond = OrDoux) { Text(erreur ?: "", color = RougeFeu, modifier = Modifier.padding(14.dp)) } }
        } else {
            val d = donnees ?: JSONObject()
            val taches = d.optJSONArray("taches")?.objets().orEmpty()
            val rdvs = d.optJSONArray("evenements")?.objets().orEmpty()
            val echeances = d.optJSONArray("echeances_clients")?.objets().orEmpty()

            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                    CarteDonald(modifier = Modifier.weight(1f).clickable { allerVers(1) }) {
                        Column(Modifier.padding(14.dp)) {
                            Text("TÂCHES DU JOUR", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = GrisTexte)
                            Text("${taches.size}", fontSize = 24.sp, fontWeight = FontWeight.ExtraBold)
                        }
                    }
                    CarteDonald(modifier = Modifier.weight(1f).clickable { allerVers(4) }, fond = OrDoux) {
                        Column(Modifier.padding(14.dp)) {
                            Text("À VALIDER", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = GrisTexte)
                            Text("${d.optInt("mouvements_a_valider")}", fontSize = 24.sp, fontWeight = FontWeight.ExtraBold)
                        }
                    }
                }
            }

            item { TitreSection("À faire aujourd’hui (${taches.size})") }
            if (taches.isEmpty()) {
                item { CarteDonald { Text("Aucune tâche urgente pour aujourd’hui.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
            } else {
                items(taches) { t ->
                    LigneTache(t = t, surBasculer = {
                        scope.launch {
                            runCatching { api.basculerTache(t.optInt("id")) }
                            charger()
                        }
                    })
                }
            }

            item { TitreSection("Agenda du jour (${rdvs.size})") }
            if (rdvs.isEmpty()) {
                item { CarteDonald { Text("Aucun rendez-vous aujourd’hui.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
            } else {
                items(rdvs) { r ->
                    CarteLigne(titre = r.optString("titre"), sous = "${r.optString("debut_at")} · ${r.optString("pole")}")
                }
            }

            if (echeances.isNotEmpty()) {
                item { TitreSection("Échéances clients (7 j)") }
                items(echeances) { m ->
                    CarteLigne(titre = m.optString("titre"), sous = m.optString("prochaine_echeance"))
                }
            }
        }
    }
}

@Composable
fun EcranTaches(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var filtre by remember { mutableStateOf("ouvertes") }
    var liste by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var nouveauTitre by remember { mutableStateOf("") }
    var poleChoisi by remember { mutableStateOf("cabinet") }
    var prioriteChoisie by remember { mutableStateOf("normale") }
    var formulaireOuvert by remember { mutableStateOf(false) }
    var erreur by remember { mutableStateOf<String?>(null) }
    var enCours by remember { mutableStateOf(false) }
    var chargement by remember { mutableStateOf(true) }

    fun charger(f: String = filtre) {
        chargement = true
        erreur = null
        scope.launch {
            runCatching { api.taches(f).objets() }
                .onSuccess { liste = it }
                .onFailure { e ->
                    if (e is ApiException && e.code == 401) surExpire()
                    else erreur = e.message
                }
            chargement = false
        }
    }

    fun soumettreTache() {
        val titre = nouveauTitre.trim()
        if (titre.isEmpty()) {
            formulaireOuvert = !formulaireOuvert
            return
        }
        enCours = true
        erreur = null
        scope.launch {
            runCatching { api.creerTache(titre, poleChoisi, prioriteChoisie) }
                .onSuccess {
                    nouveauTitre = ""
                    formulaireOuvert = false
                    charger()
                }
                .onFailure { e ->
                    if (e is ApiException && e.code == 401) surExpire()
                    else erreur = e.message ?: "Impossible de créer la tâche."
                }
            enCours = false
        }
    }

    LaunchedEffect(filtre) { charger(filtre) }

    Column(modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp)) {
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Column {
                Text("ORGANISATION", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
                Text("Tâches", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
            }
            Pilule(texte = if (formulaireOuvert) "Fermer" else "+ Nouvelle tâche", actif = true, onClick = { formulaireOuvert = !formulaireOuvert })
        }
        Spacer(Modifier.height(10.dp))

        LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            items(listOf("jour" to "Aujourd’hui", "ouvertes" to "Ouvertes", "faites" to "Terminées")) { (cle, libelle) ->
                Pilule(texte = libelle, actif = filtre == cle, onClick = { filtre = cle })
            }
        }
        Spacer(Modifier.height(12.dp))

        CarteDonald {
            Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        value = nouveauTitre,
                        onValueChange = { nouveauTitre = it },
                        placeholder = { Text("Nouvelle tâche…") },
                        singleLine = true,
                        colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = NoirDonald, unfocusedBorderColor = TraitDoux),
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.weight(1f),
                    )
                    Button(
                        onClick = { soumettreTache() },
                        enabled = !enCours,
                        colors = ButtonDefaults.buttonColors(containerColor = OrDonald, contentColor = NoirDonald),
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.height(52.dp),
                    ) {
                        if (enCours) CircularProgressIndicator(strokeWidth = 2.dp, color = NoirDonald, modifier = Modifier.size(18.dp))
                        else Icon(Icons.Default.Add, contentDescription = "Ajouter")
                    }
                }

                if (formulaireOuvert || nouveauTitre.isNotBlank()) {
                    Text("Pôle", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte)
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        items(listOf("cabinet" to "Cabinet", "finances" to "Finances", "famille" to "Famille", "eglise" to "Église", "sante" to "Santé")) { (c, l) ->
                            Pilule(texte = l, actif = poleChoisi == c, onClick = { poleChoisi = c })
                        }
                    }
                    Text("Priorité", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte)
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        items(listOf("normale" to "Normale", "haute" to "Haute", "urgente" to "Urgente")) { (c, l) ->
                            Pilule(texte = l, actif = prioriteChoisie == c, onClick = { prioriteChoisie = c })
                        }
                    }
                }
            }
        }

        erreur?.let {
            Spacer(Modifier.height(8.dp))
            CarteDonald(fond = OrDoux) { Text(it, color = RougeFeu, fontSize = 13.sp, modifier = Modifier.padding(12.dp)) }
        }

        Spacer(Modifier.height(12.dp))
        if (chargement) {
            Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = NoirDonald) }
        } else if (liste.isEmpty()) {
            CarteDonald { Text("Aucune tâche dans cette rubrique.", color = GrisTexte, modifier = Modifier.padding(16.dp)) }
        } else {
            LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(liste) { t ->
                    LigneTache(t = t, surBasculer = {
                        scope.launch {
                            runCatching { api.basculerTache(t.optInt("id")) }
                            charger()
                        }
                    })
                }
            }
        }
    }
}

@Composable
private fun LigneTache(t: JSONObject, surBasculer: () -> Unit) {
    val faite = t.optString("statut") == "fait"
    val priorite = t.optString("priorite")
    val couleurFeu = when (priorite) {
        "haute", "urgente" -> RougeFeu
        "normale" -> OrangeFeu
        else -> VertFeu
    }
    CarteDonald {
        Row(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 10.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            IconButton(onClick = surBasculer) {
                Icon(
                    if (faite) Icons.Default.CheckCircle else Icons.Default.RadioButtonUnchecked,
                    contentDescription = "Basculer",
                    tint = if (faite) VertFeu else NoirDonald,
                )
            }
            Column(modifier = Modifier.weight(1f)) {
                Text(t.optString("titre"), fontWeight = FontWeight.Bold, fontSize = 15.sp)
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Box(Modifier.size(8.dp).clip(CircleShape).background(couleurFeu))
                    Text("${t.optString("pole")} · $priorite", color = GrisTexte, fontSize = 12.sp)
                }
            }
        }
    }
}

data class BulleChat(val moi: Boolean, val texte: String)

@Composable
fun EcranDonald(
    api: ClientApiDonald,
    dicteeDemandee: (onResult: (String) -> Unit) -> Unit,
    lireVoix: (String) -> Unit,
    surExpire: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    val messages = remember { mutableStateListOf<BulleChat>() }
    var saisie by remember { mutableStateOf("") }
    var conversationId by remember { mutableStateOf<Int?>(null) }
    var envoi by remember { mutableStateOf(false) }

    fun envoyer(texte: String) {
        if (texte.isBlank() || envoi) return
        val propre = texte.trim()
        saisie = ""
        messages.add(BulleChat(true, propre))
        envoi = true
        scope.launch {
            runCatching { api.parlerADonald(propre, conversationId) }
                .onSuccess { rep ->
                    conversationId = rep.optInt("conversation_id").takeIf { it > 0 } ?: conversationId
                    val reponse = rep.optString("reponse")
                    messages.add(BulleChat(false, reponse))
                    lireVoix(reponse)
                }
                .onFailure { e ->
                    if (e is ApiException && e.code == 401) surExpire()
                    else messages.add(BulleChat(false, "Erreur : ${e.message}"))
                }
            envoi = false
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp)) {
        LazyColumn(
            modifier = Modifier.weight(1f).fillMaxWidth(),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            if (messages.isEmpty()) {
                item {
                    Column(
                        modifier = Modifier.fillMaxWidth().padding(vertical = 32.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Text("Donalde", fontSize = 36.sp, fontWeight = FontWeight.ExtraBold)
                        Text(
                            "Dites-moi ce que vous avez à faire, je le range au bon endroit. Je peux aussi agir sur TaskFlow et envoyer vos SMS.",
                            color = GrisTexte,
                            fontSize = 14.sp,
                        )
                    }
                }
            }
            items(messages) { m ->
                Box(
                    modifier = Modifier.fillMaxWidth(),
                    contentAlignment = if (m.moi) Alignment.CenterEnd else Alignment.CenterStart,
                ) {
                    Surface(
                        color = if (m.moi) NoirDonald else Blanc,
                        contentColor = if (m.moi) Blanc else NoirDonald,
                        shape = RoundedCornerShape(18.dp),
                        border = if (m.moi) null else BorderStroke(1.dp, TraitDoux),
                        modifier = Modifier.widthIn(max = 310.dp),
                    ) {
                        Text(text = m.texte, modifier = Modifier.padding(14.dp), fontSize = 15.sp)
                    }
                }
            }
            if (envoi) {
                item { Text("Donalde réfléchit…", color = GrisTexte, fontSize = 13.sp) }
            }
        }

        Spacer(Modifier.height(10.dp))
        Surface(
            color = Blanc,
            shape = RoundedCornerShape(24.dp),
            border = BorderStroke(1.5.dp, TraitDoux),
            modifier = Modifier.fillMaxWidth(),
        ) {
            Row(
                modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                Box(
                    modifier = Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(OrDonald)
                        .border(2.dp, NoirDonald, CircleShape)
                        .clickable { dicteeDemandee { dicte -> saisie = if (saisie.isBlank()) dicte else "$saisie $dicte" } },
                    contentAlignment = Alignment.Center,
                ) {
                    Icon(Icons.Default.Mic, contentDescription = "Dicter", tint = NoirDonald)
                }
                OutlinedTextField(
                    value = saisie,
                    onValueChange = { saisie = it },
                    placeholder = { Text("Écrivez ou dictez à Donalde…") },
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Color.Transparent,
                        unfocusedBorderColor = Color.Transparent,
                    ),
                    modifier = Modifier.weight(1f),
                    maxLines = 4,
                )
                IconButton(
                    onClick = { envoyer(saisie) },
                    enabled = !envoi && saisie.isNotBlank(),
                    modifier = Modifier.size(44.dp).clip(CircleShape).background(if (saisie.isNotBlank()) OrDonald else FondDonald),
                ) {
                    Icon(Icons.AutoMirrored.Filled.Send, contentDescription = "Envoyer", tint = NoirDonald)
                }
            }
        }
    }
}

@Composable
fun EcranAgenda(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var rdvs by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        scope.launch {
            runCatching { api.agenda().objets() }
                .onSuccess { rdvs = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Text("ORGANISATION", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
            Text("Agenda (7 jours)", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else if (rdvs.isEmpty()) {
            item { CarteDonald { Text("Aucun rendez-vous sur cette période.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
        } else {
            items(rdvs) { r ->
                CarteLigne(titre = r.optString("titre"), sous = "${r.optString("debut_at")} · ${r.optString("pole")}")
            }
        }
    }
}

@Composable
fun EcranFinances(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var comptes by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        scope.launch {
            runCatching { api.tresorerie().optJSONArray("comptes")?.objets().orEmpty() }
                .onSuccess { comptes = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Text("FINANCES", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
            Text("Trésorerie (FCFA)", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else {
            items(comptes) { c ->
                CarteDonald {
                    Row(Modifier.fillMaxWidth().padding(16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(c.optString("libelle"), fontWeight = FontWeight.Bold)
                            Text(c.optString("perimetre"), color = GrisTexte, fontSize = 12.sp)
                        }
                        Pilule("${c.optLong("solde")} FCFA", fond = OrDoux)
                    }
                }
            }
        }
    }
}

@Composable
fun EcranClients(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var clients by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        scope.launch {
            runCatching { api.tiers().objets() }
                .onSuccess { clients = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Text("RELATIONS", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
            Text("Clients & Tiers (${clients.size})", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else if (clients.isEmpty()) {
            item { CarteDonald { Text("Aucun client enregistré.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
        } else {
            items(clients) { t ->
                CarteLigne(titre = t.optString("raison_sociale"), sous = "${t.optString("type")} · ${t.optString("telephone")}")
            }
        }
    }
}

@Composable
fun EcranRapports(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var rapports by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        scope.launch {
            runCatching { api.rapports().objets() }
                .onSuccess { rapports = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Text("PILOTAGE", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
            Text("Rapports & briefings", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else if (rapports.isEmpty()) {
            item { CarteDonald { Text("Aucun rapport disponible.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
        } else {
            items(rapports) { r ->
                CarteLigne(titre = r.optString("titre").ifBlank { r.optString("type") }, sous = r.optString("contenu"))
            }
        }
    }
}

@Composable
fun EcranMissions(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var missions by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        scope.launch {
            runCatching { api.missions().objets() }
                .onSuccess { missions = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Text("RELATIONS", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
            Text("Missions (${missions.size})", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else if (missions.isEmpty()) {
            item { CarteDonald { Text("Aucune mission enregistrée.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
        } else {
            items(missions) { m ->
                CarteLigne(titre = m.optString("titre"), sous = "${m.optString("metier")} · échéance ${m.optString("prochaine_echeance")}")
            }
        }
    }
}

@Composable
fun EcranNotifications(api: ClientApiDonald, surExpire: () -> Unit) {
    val scope = rememberCoroutineScope()
    var notifs by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var chargement by remember { mutableStateOf(true) }

    fun charger() {
        chargement = true
        scope.launch {
            runCatching { api.notifications().objets() }
                .onSuccess { notifs = it }
                .onFailure { if (it is ApiException && it.code == 401) surExpire() }
            chargement = false
        }
    }

    LaunchedEffect(Unit) { charger() }

    LazyColumn(
        modifier = Modifier.fillMaxSize().background(FondDonald).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column {
                    Text("SYSTÈME", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = GrisTexte, letterSpacing = 1.sp)
                    Text("Notifications", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
                }
                if (notifs.isNotEmpty()) {
                    Pilule(texte = "Tout marquer lu", actif = true, onClick = {
                        scope.launch {
                            runCatching { api.toutMarquerLu() }
                            charger()
                        }
                    })
                }
            }
        }
        if (chargement) {
            item { CircularProgressIndicator(color = NoirDonald) }
        } else if (notifs.isEmpty()) {
            item { CarteDonald { Text("Aucune notification.", color = GrisTexte, modifier = Modifier.padding(16.dp)) } }
        } else {
            items(notifs) { n ->
                val data = n.optJSONObject("data") ?: JSONObject()
                CarteLigne(
                    titre = data.optString("titre").ifBlank { "Notification" },
                    sous = data.optString("message").ifBlank { n.optString("created_at") },
                )
            }
        }
    }
}

@Composable
private fun TitreSection(texte: String) {
    Text(texte, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, modifier = Modifier.padding(top = 4.dp))
}

@Composable
private fun CarteLigne(titre: String, sous: String) {
    CarteDonald {
        Column(modifier = Modifier.padding(14.dp)) {
            Text(titre, fontWeight = FontWeight.Bold, fontSize = 15.sp)
            if (sous.isNotBlank()) {
                Spacer(Modifier.height(2.dp))
                Text(sous, color = GrisTexte, fontSize = 13.sp)
            }
        }
    }
}
