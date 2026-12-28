package uz.rizqim.courier

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine

class MainActivity : FlutterActivity() {
    private var device: DeviceChannel? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        CourierChannel(this).attach(flutterEngine.dartExecutor.binaryMessenger)
        // Battery and notification pages, Do Not Disturb, the in-app offer ring (lib/src/platform/device_settings.dart)
        device = DeviceChannel(this).also { it.attach(flutterEngine.dartExecutor.binaryMessenger) }
    }

    override fun onDestroy() {
        device?.release()
        device = null
        super.onDestroy()
    }

    override fun onResume() {
        super.onResume()
        // Visible again: a location service that was killed while the courier is on shift comes back by itself
        LocationService.resumeIfWanted(this)
    }
}
