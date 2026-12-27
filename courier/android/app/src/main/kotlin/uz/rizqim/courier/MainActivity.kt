package uz.rizqim.courier

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        CourierChannel(this).attach(flutterEngine.dartExecutor.binaryMessenger)
    }

    override fun onResume() {
        super.onResume()
        // Visible again: a location service that was killed while the courier is on shift comes back by itself
        LocationService.resumeIfWanted(this)
    }
}
