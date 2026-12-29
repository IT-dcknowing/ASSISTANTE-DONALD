package com.dcknowing.donald

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color as CouleurAndroid
import android.net.ConnectivityManager
import android.net.Network
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.provider.Settings
import android.view.ViewGroup
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.MimeTypeMap
import android.webkit.PermissionRequest
import android.webkit.RenderProcessGoneDetail
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import com.dcknowing.donald.alertes.Alertes
import com.dcknowing.donald.ui.ecrans.EcranBienvenue
import com.dcknowing.donald.ui.theme.Blanc
import com.dcknowing.donald.ui.theme.FondDonald
import com.dcknowing.donald.ui.theme.GrisTexte
import com.dcknowing.donald.ui.theme.NoirDonald
import com.dcknowing.donald.ui.theme.OrDonald
import com.dcknowing.donald.ui.theme.ThemeDonald

class MainActivity : ComponentActivity() {
    private var webView: WebView? = null
    private var fileCallback: ValueCallback<Array<Uri>>? = null
    private var pendingAudioRequest: PermissionRequest? = null

    private var progression by mutableIntStateOf(0)
    private var horsLigne by mutableStateOf(false)
    private var afficherBienvenue by mutableStateOf(true)

    private val lanceurFichier = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        fileCallback?.onReceiveValue(if (result.resultCode == Activity.RESULT_OK) fichiersChoisis(result.data) else null)
        fileCallback = null
    }

    private val lanceurMicro = registerForActivityResult(ActivityResultContracts.RequestPermission()) { accorde ->
        val req = pendingAudioRequest
        pendingAudioRequest = null
        if (req != null) {
            if (accorde) req.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) else req.deny()
        }
    }

    /** Accordée ou non, la page relit l'état des alertes en revenant au premier plan. */
    private val lanceurNotifications = registerForActivityResult(ActivityResultContracts.RequestPermission()) {}

    /** Le réseau revient pendant que Donalde est ouverte : la page se recharge et les alertes en attente arrivent. */
    private val surReseau = object : ConnectivityManager.NetworkCallback() {
        override fun onAvailable(network: Network) {
            runOnUiThread {
                Alertes.releverBientotSiActives(applicationContext)
                if (horsLigne) recharger()
            }
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // Android 15 étend l'application sous les barres du téléphone : même comportement partout, avec des marges.
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.light(CouleurAndroid.TRANSPARENT, CouleurAndroid.TRANSPARENT),
            navigationBarStyle = SystemBarStyle.light(CouleurAndroid.TRANSPARENT, CouleurAndroid.TRANSPARENT),
        )
        // Ouverte depuis une alerte : la page demandée d'abord, sans l'écran d'accueil.
        afficherBienvenue = adresseDemandee(intent) == null

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val wv = webView ?: return quitter()
                // La page referme d'abord un document, un menu ou une boîte ouverts (resources/js/application.js).
                wv.evaluateJavascript("window.donaldeRetour ? window.donaldeRetour() === true : false") { refermee ->
                    if (refermee == "true") return@evaluateJavascript
                    if (wv.canGoBack()) wv.goBack() else quitter()
                }
            }

            private fun quitter() {
                isEnabled = false
                onBackPressedDispatcher.onBackPressed()
                isEnabled = true
            }
        })

        setContent {
            ThemeDonald {
                Box(modifier = Modifier.fillMaxSize().background(Blanc)) {
                    AndroidView(
                        modifier = Modifier.fillMaxSize().safeDrawingPadding(),
                        factory = { ctx ->
                            WebView(ctx).apply {
                                webView = this
                                // Sans cela la page se croit haute de zéro et les hauteurs d'écran (dvh) sont fausses.
                                layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
                                CookieManager.getInstance().setAcceptCookie(true)
                                CookieManager.getInstance().setAcceptThirdPartyCookies(this, true)

                                settings.apply {
                                    javaScriptEnabled = true
                                    domStorageEnabled = true
                                    databaseEnabled = true
                                    mediaPlaybackRequiresUserGesture = false
                                    // Les fichiers choisis arrivent par le sélecteur : la page n'a rien à lire dans le téléphone.
                                    allowFileAccess = false
                                    cacheMode = WebSettings.LOAD_DEFAULT
                                    mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
                                    userAgentString = userAgentString.replace("; wv)", ")") + " DonaldAndroid/1.0"
                                }

                                webViewClient = object : WebViewClient() {
                                    override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                                        val uri = request?.url ?: return false
                                        // Aperçu d'un document dans son cadre isolé : la page et ses règles s'en chargent.
                                        if (!request.isForMainFrame) return false
                                        if (resteIci(uri)) return false
                                        // Liens externes (wa.me, tel:, mailto:, etc.) -> appli native du téléphone
                                        runCatching { startActivity(Intent(Intent.ACTION_VIEW, uri)) }
                                            .onFailure { dire("Aucune application de ce téléphone n’ouvre ce lien.") }
                                        return true
                                    }

                                    /** Le téléphone a manqué de mémoire : la page repart au lieu de fermer l'application. */
                                    override fun onRenderProcessGone(view: WebView?, detail: RenderProcessGoneDetail?): Boolean {
                                        webView = null
                                        recreate()
                                        return true
                                    }

                                    override fun onPageFinished(view: WebView?, url: String?) {
                                        CookieManager.getInstance().flush()
                                    }

                                    override fun onReceivedError(view: WebView?, request: WebResourceRequest?, error: WebResourceError?) {
                                        if (request?.isForMainFrame == true) {
                                            horsLigne = true
                                        }
                                    }
                                }

                                webChromeClient = object : WebChromeClient() {
                                    override fun onProgressChanged(view: WebView?, newProgress: Int) {
                                        progression = newProgress
                                    }

                                    override fun onPermissionRequest(request: PermissionRequest) {
                                        // Le micro, pour Donalde seulement : ni caméra, ni autre site.
                                        val micro = arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE)
                                        if (request.origin.host != HOTE_DONALD || !request.resources.contains(micro[0])) {
                                            request.deny()
                                        } else if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
                                            request.grant(micro)
                                        } else {
                                            pendingAudioRequest = request
                                            lanceurMicro.launch(Manifest.permission.RECORD_AUDIO)
                                        }
                                    }

                                    override fun onShowFileChooser(
                                        webView: WebView?,
                                        filePathCallback: ValueCallback<Array<Uri>>?,
                                        fileChooserParams: FileChooserParams?,
                                    ): Boolean {
                                        fileCallback?.onReceiveValue(null)
                                        fileCallback = filePathCallback
                                        runCatching { lanceurFichier.launch(choixDeFichiers(fileChooserParams)) }.onFailure {
                                            fileCallback = null
                                            filePathCallback?.onReceiveValue(null)
                                            dire("Aucune application de ce téléphone ne permet de choisir un fichier.")
                                        }
                                        return true
                                    }
                                }

                                setDownloadListener { url, userAgent, contentDisposition, mimetype, _ ->
                                    telecharger(url, userAgent, contentDisposition, mimetype)
                                }

                                addJavascriptInterface(
                                    PontDonaldMobile(
                                        contexte = applicationContext,
                                        surConnexion = { runOnUiThread { afficherBienvenue = true } },
                                        surActivation = { jeton, chemin -> runOnUiThread { activerAlertes(jeton, chemin) } },
                                        surPleinEcran = { runOnUiThread { autoriserPleinEcran() } },
                                        surEssai = { runOnUiThread { if (pageDeDonalde()) Alertes.programmerEssai(applicationContext) } },
                                    ),
                                    "DonaldMobile",
                                )

                                loadUrl(adresseDemandee(intent) ?: URL_DONALD)
                            }
                        },
                    )

                    if (progression in 1..99) {
                        LinearProgressIndicator(
                            progress = { progression / 100f },
                            color = OrDonald,
                            trackColor = FondDonald,
                            modifier = Modifier.safeDrawingPadding().fillMaxWidth().height(3.dp).align(Alignment.TopCenter),
                        )
                    }

                    if (horsLigne) {
                        Column(
                            modifier = Modifier.fillMaxSize().background(FondDonald).padding(24.dp),
                            verticalArrangement = Arrangement.Center,
                            horizontalAlignment = Alignment.CenterHorizontally,
                        ) {
                            Text("Donalde", fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = NoirDonald)
                            Spacer(Modifier.height(8.dp))
                            Text("Pas de connexion Internet. La page revient dès que le réseau revient.", color = GrisTexte)
                            Spacer(Modifier.height(20.dp))
                            Button(
                                onClick = { recharger() },
                                colors = ButtonDefaults.buttonColors(containerColor = OrDonald, contentColor = NoirDonald),
                                shape = RoundedCornerShape(14.dp),
                            ) {
                                Text("Réessayer", fontWeight = FontWeight.Bold)
                            }
                        }
                    }

                    EcranBienvenue(visible = afficherBienvenue, surFin = { afficherBienvenue = false })
                }
            }
        }
    }

    /** Une alerte touchée ouvre sa page, même si l'application est déjà ouverte. */
    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        adresseDemandee(intent)?.let { webView?.loadUrl(it) }
    }

    override fun onStart() {
        super.onStart()
        Alertes.auPremierPlan = true
        Alertes.planifierReleve(applicationContext)
        getSystemService(ConnectivityManager::class.java).registerDefaultNetworkCallback(surReseau)
    }

    override fun onStop() {
        Alertes.auPremierPlan = false
        getSystemService(ConnectivityManager::class.java).unregisterNetworkCallback(surReseau)
        super.onStop()
    }

    private fun recharger() {
        horsLigne = false
        webView?.let { if (it.url.isNullOrBlank()) it.loadUrl(URL_DONALD) else it.reload() }
    }

    private fun dire(message: String) = Toast.makeText(this, message, Toast.LENGTH_LONG).show()

    /**
     * Restent dans l'application : les pages du cabinet et les pages de
     * connexion de Google et de Microsoft, qui reviennent ensuite à Donalde.
     * Le reste (Drive, sites, téléphone, mail) s'ouvre dans l'application prévue.
     */
    private fun resteIci(uri: Uri): Boolean {
        if (uri.scheme != "https") return false
        val hote = uri.host.orEmpty()
        return hote == "dc-knowing.com" || hote.endsWith(".dc-knowing.com") ||
            hote in CONNEXIONS_MICROSOFT ||
            ((hote == "google.com" || hote.endsWith(".google.com") || hote.endsWith(".googleusercontent.com")) && hote !in APPLICATIONS_GOOGLE)
    }

    /** Une extension (.xlsx) est traduite dans le type attendu par Android ; plusieurs fichiers si la page l'accepte. */
    private fun choixDeFichiers(demande: WebChromeClient.FileChooserParams?): Intent {
        val types = demande?.acceptTypes.orEmpty()
            .flatMap { it.split(",") }
            .map { it.trim().lowercase() }
            .filter { it.isNotEmpty() }
            .map { if (it.startsWith(".")) MimeTypeMap.getSingleton().getMimeTypeFromExtension(it.drop(1)) ?: "*/*" else it }
            .distinct()
        return Intent(Intent.ACTION_GET_CONTENT).apply {
            addCategory(Intent.CATEGORY_OPENABLE)
            type = types.singleOrNull() ?: "*/*"
            if (types.size > 1 && "*/*" !in types) putExtra(Intent.EXTRA_MIME_TYPES, types.toTypedArray())
            putExtra(Intent.EXTRA_ALLOW_MULTIPLE, demande?.mode == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE)
        }
    }

    private fun fichiersChoisis(donnees: Intent?): Array<Uri>? {
        val lot = donnees?.clipData
        val choisis = if (lot != null) (0 until lot.itemCount).mapNotNull { lot.getItemAt(it).uri } else listOfNotNull(donnees?.data)
        // Seul un document remis par le sélecteur est envoyé, jamais un chemin interne du téléphone.
        return choisis.filter { it.scheme == "content" }.toTypedArray().takeIf { it.isNotEmpty() }
    }

    private fun telecharger(adresse: String, agent: String?, disposition: String?, type: String?) {
        runCatching {
            val uri = Uri.parse(adresse)
            require(uri.scheme == "https")
            val nom = URLUtil.guessFileName(adresse, disposition, type)
            val requete = DownloadManager.Request(uri).apply {
                setTitle(nom)
                setMimeType(type)
                addRequestHeader("User-Agent", agent.orEmpty())
                if (uri.host == HOTE_DONALD) CookieManager.getInstance().getCookie(adresse)?.let { addRequestHeader("Cookie", it) }
                setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                    setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, nom)
                } else {
                    // Avant Android 10, le dossier commun demande une autorisation : le fichier s'ouvre depuis la notification.
                    setDestinationInExternalFilesDir(this@MainActivity, Environment.DIRECTORY_DOWNLOADS, nom)
                }
            }
            (getSystemService(DOWNLOAD_SERVICE) as DownloadManager).enqueue(requete)
        }
            .onSuccess { dire("Téléchargement lancé. Touchez la notification pour ouvrir le fichier.") }
            .onFailure { dire("Ce fichier n’a pas pu être téléchargé.") }
    }

    /** Seule une page de Donalde peut être ouverte ainsi, jamais une autre adresse. */
    private fun adresseDemandee(intention: Intent?): String? {
        val lien = intention?.getStringExtra(Alertes.EXTRA_LIEN) ?: return null
        val adresse = Uri.parse(URL_DONALD + lien)
        return if (lien.startsWith("/") && adresse.host == HOTE_DONALD) adresse.toString() else null
    }

    /** Le pont est visible de toute page affichée (connexion Google comprise) : seul Donalde est écouté. */
    private fun pageDeDonalde(): Boolean {
        val page = Uri.parse(webView?.url.orEmpty())
        return page.scheme == "https" && page.host == HOTE_DONALD
    }

    /** Ouvre l'écran d'Android où la personne accorde elle-même le plein écran. */
    private fun autoriserPleinEcran() {
        if (!pageDeDonalde() || Build.VERSION.SDK_INT < Build.VERSION_CODES.UPSIDE_DOWN_CAKE) return
        runCatching { startActivity(Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT, Uri.parse("package:$packageName"))) }
            .onFailure { dire("Ouvrez Paramètres, Applications, Donalde, puis autorisez les notifications en plein écran.") }
    }

    private fun activerAlertes(jeton: String, chemin: String) {
        if (!pageDeDonalde()) return
        Alertes.activer(applicationContext, jeton, chemin)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            lanceurNotifications.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    private class PontDonaldMobile(
        private val contexte: Context,
        private val surConnexion: () -> Unit,
        private val surActivation: (String, String) -> Unit,
        private val surPleinEcran: () -> Unit,
        private val surEssai: () -> Unit,
    ) {
        @JavascriptInterface
        fun rejouerBienvenue() {
            surConnexion()
        }

        @JavascriptInterface
        fun alertesActives(): Boolean = Alertes.actives(contexte)

        @JavascriptInterface
        fun alertesAProposer(): Boolean = Alertes.aProposer(contexte)

        @JavascriptInterface
        fun activerAlertes(jeton: String, chemin: String) {
            surActivation(jeton, chemin)
        }

        @JavascriptInterface
        fun pleinEcranAutorise(): Boolean = Alertes.pleinEcranAutorise(contexte)

        @JavascriptInterface
        fun autoriserPleinEcran() {
            surPleinEcran()
        }

        @JavascriptInterface
        fun essayerPleinEcran() {
            surEssai()
        }
    }

    companion object {
        private const val HOTE_DONALD = "donald.dc-knowing.com"
        const val URL_DONALD = "https://$HOTE_DONALD"

        private val CONNEXIONS_MICROSOFT = setOf("login.microsoftonline.com", "login.live.com", "account.live.com", "login.microsoft.com")
        private val APPLICATIONS_GOOGLE = setOf("docs.google.com", "drive.google.com", "mail.google.com", "calendar.google.com", "meet.google.com", "maps.google.com")
    }
}
