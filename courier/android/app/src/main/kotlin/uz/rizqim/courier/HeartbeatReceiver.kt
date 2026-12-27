package uz.rizqim.courier

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/**
 * The alarm that wakes the running location service when the phone sleeps (a timer in the process does not fire in
 * Doze; `setAndAllowWhileIdle` does, about once in nine minutes at worst). It never starts the service: a service
 * that the system killed comes back only when the courier opens the app (docs/PHASE7_PLAN.md 3: Android 14+ does not
 * let a `location` service start from the background).
 */
class HeartbeatReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent?) {
        LocationService.poke()
    }
}
