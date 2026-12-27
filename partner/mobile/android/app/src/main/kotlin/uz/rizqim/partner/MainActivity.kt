package uz.rizqim.partner

import android.content.Intent
import android.os.Bundle
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import uz.rizqim.partner.alert.AlertChannel
import uz.rizqim.partner.alert.AlertNotifier
import uz.rizqim.partner.alert.AlertRuntime
import uz.rizqim.partner.alert.AppFront

class MainActivity : FlutterActivity() {
    private var alertChannel: AlertChannel? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // The channels exist from the first launch, so the user finds them in the system settings before any push
        AlertRuntime.io.execute {
            try {
                AlertNotifier(applicationContext).ensureChannels()
            } catch (_: RuntimeException) {
                // created again with the first notification
            }
        }
        AlertChannel.remember(intent, restored = savedInstanceState != null)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        alertChannel = AlertChannel(this).also { it.attach(flutterEngine.dartExecutor.binaryMessenger) }
    }

    override fun cleanUpFlutterEngine(flutterEngine: FlutterEngine) {
        // the Dart side that promised to ring is gone
        AppFront.inAppRinger = false
        alertChannel = null
        super.cleanUpFlutterEngine(flutterEngine)
    }

    override fun onStart() {
        super.onStart()
        AppFront.visible = true
        // The person is looking at the app: the fallback service's sound ends and a test ring is over. No alert is
        // stopped by this; an unanswered order rings again with its next repeat (AlertHandler.appOpened).
        AlertRuntime.io.execute {
            try {
                AlertRuntime.handler(applicationContext).appOpened()
            } catch (_: RuntimeException) {
                // the sound ends by its own limit
            }
        }
    }

    override fun onStop() {
        AppFront.visible = false
        super.onStop()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        AlertChannel.remember(intent, restored = false)
        alertChannel?.notifyOpened()
    }
}
