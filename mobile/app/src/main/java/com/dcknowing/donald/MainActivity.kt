package com.dcknowing.donald

import android.Manifest
import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.view.ViewGroup
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.compose.setContent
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
        val uris = WebChromeClient.FileChooserParams.parseResult(result.resultCode, result.data)
        fileCallback?.onReceiveValue(uris)
        fileCallback = null
    }

    private val lanceurMicro = registerForActivityResult(ActivityResultContracts.RequestPermission()) { accorde ->
        val req = pendingAudioRequest
        pendingAudioRequest = null
        if (req != null) {
            if (accorde) req.grant(req.resources) else req.deny()
        }
    }

    /** Accordée ou non, la page relit l'état des alertes en revenant au premier plan. */
    private val lanceurNotifications = registerForActivityResult(ActivityResultContracts.RequestPermission()) {}

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val wv = webView
                if (wv != null && wv.canGoBack()) {
                    wv.goBack()
                } else {
                    isEnabled = false
                    onBackPressedDispatcher.onBackPressed()
                }
            }
        })

        setContent {
            ThemeDonald {
                Box(modifier = Modifier.fillMaxSize().background(FondDonald)) {
                    AndroidView(
                        modifier = Modifier.fillMaxSize(),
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
                                    allowFileAccess = true
                                    cacheMode = WebSettings.LOAD_DEFAULT
                                    mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
                                    userAgentString = userAgentString.replace("; wv)", ")") + " DonaldAndroid/1.0"
                                }

                                webViewClient = object : WebViewClient() {
                                    override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                                        val uri = request?.url ?: return false
                                        val scheme = uri.scheme ?: return false
                                        if (scheme == "http" || scheme == "https") {
                                            val host = uri.host.orEmpty()
                                            if (host == "dc-knowing.com" || host.endsWith(".dc-knowing.com") || host == "google.com" || host.endsWith(".google.com") || host.endsWith(".googleusercontent.com") || host == "127.0.0.1" || host == "10.0.2.2") {
                                                return false
                                            }
                                        }
                                        // Liens externes (wa.me, tel:, mailto:, etc.) -> appli native du téléphone
                                        runCatching { startActivity(Intent(Intent.ACTION_VIEW, uri)) }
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
                                        val micro = PermissionRequest.RESOURCE_AUDIO_CAPTURE
                                        if (request.resources.contains(micro)) {
                                            val ok = ContextCompat.checkSelfPermission(ctx, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED
                                            if (ok) {
                                                request.grant(request.resources)
                                            } else {
                                                pendingAudioRequest = request
                                                lanceurMicro.launch(Manifest.permission.RECORD_AUDIO)
                                            }
                                        } else {
                                            request.grant(request.resources)
                                        }
                                    }

                                    override fun onShowFileChooser(
                                        webView: WebView?,
                                        filePathCallback: ValueCallback<Array<Uri>>?,
                                        fileChooserParams: FileChooserParams?,
                                    ): Boolean {
                                        fileCallback?.onReceiveValue(null)
                                        fileCallback = filePathCallback
                                        val intent = fileChooserParams?.createIntent() ?: return false
                                        runCatching { lanceurFichier.launch(intent) }
                                        return true
                                    }
                                }

                                setDownloadListener { url, userAgent, contentDisposition, mimetype, _ ->
                                    runCatching {
                                        val req = DownloadManager.Request(Uri.parse(url)).apply {
                                            setMimeType(mimetype)
                                            addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url))
                                            addRequestHeader("User-Agent", userAgent)
                                            setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                                            setDestinationInExternalPublicDir(
                                                Environment.DIRECTORY_DOWNLOADS,
                                                URLUtil.guessFileName(url, contentDisposition, mimetype),
                                            )
                                        }
                                        val dm = ctx.getSystemService(DOWNLOAD_SERVICE) as DownloadManager
                                        dm.enqueue(req)
                                    }
                                }

                                addJavascriptInterface(
                                    PontDonaldMobile(
                                        contexte = applicationContext,
                                        surConnexion = { runOnUiThread { afficherBienvenue = true } },
                                        surActivation = { jeton, chemin -> runOnUiThread { activerAlertes(jeton, chemin) } },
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
                            modifier = Modifier.fillMaxWidth().height(3.dp).align(Alignment.TopCenter),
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
                            Text("Connexion Internet indisponible pour joindre $URL_DONALD", color = GrisTexte)
                            Spacer(Modifier.height(20.dp))
                            Button(
                                onClick = {
                                    horsLigne = false
                                    webView?.loadUrl(URL_DONALD)
                                },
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
        Alertes.planifierReleve(applicationContext)
    }

    /** Seule une page de Donalde peut être ouverte ainsi, jamais une autre adresse. */
    private fun adresseDemandee(intention: Intent?): String? {
        val lien = intention?.getStringExtra(Alertes.EXTRA_LIEN) ?: return null
        val adresse = Uri.parse(URL_DONALD + lien)
        return if (lien.startsWith("/") && adresse.host == Uri.parse(URL_DONALD).host) adresse.toString() else null
    }

    /** Le pont est visible de toute page affichée (connexion Google comprise) : seul Donalde est écouté. */
    private fun activerAlertes(jeton: String, chemin: String) {
        val page = Uri.parse(webView?.url.orEmpty())
        if (page.scheme != "https" || page.host != Uri.parse(URL_DONALD).host) return
        Alertes.activer(applicationContext, jeton, chemin)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            lanceurNotifications.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    private class PontDonaldMobile(
        private val contexte: Context,
        private val surConnexion: () -> Unit,
        private val surActivation: (String, String) -> Unit,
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
    }

    companion object {
        const val URL_DONALD = "https://donald.dc-knowing.com"
    }
}
