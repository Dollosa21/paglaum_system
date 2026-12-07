package ph.paglaum.portal

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Intent
import android.graphics.Color
import android.net.Uri
import android.os.Bundle
import android.widget.Toast
import androidx.browser.customtabs.CustomTabColorSchemeParams
import androidx.browser.customtabs.CustomTabsIntent

class MainActivity : Activity() {
    private val portalUri = Uri.parse("https://paglaum-system-portal.wasmer.app/applicant")

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (savedInstanceState == null) {
            openPortal()
        }
    }

    private fun openPortal() {
        val colors = CustomTabColorSchemeParams.Builder()
            .setToolbarColor(Color.rgb(26, 75, 55))
            .build()
        val customTab = CustomTabsIntent.Builder()
            .setShowTitle(true)
            .setDefaultColorSchemeParams(colors)
            .build()

        try {
            customTab.launchUrl(this, portalUri)
        } catch (_: ActivityNotFoundException) {
            val browserIntent = Intent(Intent.ACTION_VIEW, portalUri)
            if (browserIntent.resolveActivity(packageManager) != null) {
                startActivity(browserIntent)
            } else {
                Toast.makeText(this, "Walang available na browser sa device.", Toast.LENGTH_LONG).show()
            }
        }
    }
}
