package uz.rizqim.courier

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine

class MainActivity : FlutterActivity() {
    private var device: DeviceChannel? = null
    private var tracker: CourierChannel? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        tracker = CourierChannel(this).also { it.attach(flutterEngine.dartExecutor.binaryMessenger) }
        // Battery and notification pages, Do Not Disturb, the in-app offer ring (lib/src/platform/device_settings.dart)
        device = DeviceChannel(this).also { it.attach(flutterEngine.dartExecutor.binaryMessenger) }
    }

    override fun onDestroy() {
        device?.release()
        device = null
        tracker?.release()
        tracker = null
        super.onDestroy()
    }

    override fun onStart() {
        super.onStart()
        LocationService.setVisible(this, true)
    }

    override fun onStop() {
        LocationService.setVisible(this, false)
        super.onStop()
    }

    override fun onResume() {
        super.onResume()
        // Visible again: a location service that was killed while the courier is on shift comes back by itself
        LocationService.resumeIfWanted(this)
    }
}
