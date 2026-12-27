package uz.rizqim.customer.spike;

import android.os.Bundle;
import androidx.activity.EdgeToEdge;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // A plugin of the app itself is registered before the bridge starts
        registerPlugin(SpikeDevicePlugin.class);
        super.onCreate(savedInstanceState);
        // Edge to edge on every Android version (the system forces it from Android 15 at target 35+)
        EdgeToEdge.enable(this);
    }
}
