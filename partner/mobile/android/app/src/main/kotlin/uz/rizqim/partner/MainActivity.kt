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
        // The Dart side with the alarm window is gone: what the app sounded for rings on as a notification
        AppFront.inAppRinger = false
        alertChannel?.detach()
        alertChannel = null
        AlertRuntime.later(applicationContext) { appLeft() }
        super.cleanUpFlutterEngine(flutterEngine)
    }

    override fun onStart() {
        super.onStart()
        AppFront.visible = true
        // The person is looking at the app: the fallback service's sound ends, a test ring is over, and the app
        // itself sounds for what was ringing. No alert is stopped by this (AlertHandler.appOpened).
        AlertRuntime.later(applicationContext) { appOpened() }
    }

    override fun onStop() {
        AppFront.visible = false
        // Another app, the lock screen, swiped away: what the app sounded for rings on as a notification
        AlertRuntime.later(applicationContext) { appLeft() }
        super.onStop()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        AlertChannel.remember(intent, restored = false)
        alertChannel?.notifyOpened()
    }
}
