package uz.rizqim.courier

import android.annotation.SuppressLint
import android.content.Context
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Bundle
import android.os.Looper
import com.google.android.gms.common.ConnectionResult
import com.google.android.gms.common.GoogleApiAvailability
import com.google.android.gms.location.FusedLocationProviderClient
import com.google.android.gms.location.LocationCallback
import com.google.android.gms.location.LocationRequest
import com.google.android.gms.location.LocationResult
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import uz.rizqim.courier.track.Accuracy

/**
 * Where fixes come from: the fused provider of Google Play services, or the platform `LocationManager` on a phone
 * without them (docs/PHASE7_PLAN.md 3.1). The caller holds the location permission before [start].
 */
interface LocationSource {
    val name: String

    /**
     * [Accuracy.BALANCED] keeps GPS off (a courier who stands still, or has no order). [onFailure] is called when the
     * provider refuses the request (the caller then falls back).
     */
    fun start(accuracy: Accuracy, intervalMs: Long, looper: Looper, onFix: (Location) -> Unit, onFailure: () -> Unit)

    fun stop()

    companion object {
        fun best(context: Context): LocationSource {
            val available = try {
                GoogleApiAvailability.getInstance().isGooglePlayServicesAvailable(context) == ConnectionResult.SUCCESS
            } catch (_: RuntimeException) {
                false
            }
            return if (available) FusedSource(context) else ManagerSource(context)
        }
    }
}

class FusedSource(context: Context) : LocationSource {
    override val name = "fused"

    private val client: FusedLocationProviderClient =
        LocationServices.getFusedLocationProviderClient(context.applicationContext)
    private var callback: LocationCallback? = null

    @SuppressLint("MissingPermission")
    override fun start(accuracy: Accuracy, intervalMs: Long, looper: Looper, onFix: (Location) -> Unit, onFailure: () -> Unit) {
        stop()
        // No distance filter here: a fix from the same place is needed too (it says that the courier is still there), so
        // the distance rule is applied to the fixes (TrackRules.judge), not to the request
        val priority = when (accuracy) {
            Accuracy.HIGH -> Priority.PRIORITY_HIGH_ACCURACY
            Accuracy.BALANCED -> Priority.PRIORITY_BALANCED_POWER_ACCURACY
        }
        val request = LocationRequest.Builder(priority, intervalMs)
            .setMinUpdateIntervalMillis(intervalMs / 2)
            .setWaitForAccurateLocation(false)
            .build()
        val listener = object : LocationCallback() {
            override fun onLocationResult(result: LocationResult) {
                for (location in result.locations) onFix(location)
            }
        }
        callback = listener
        try {
            client.requestLocationUpdates(request, listener, looper).addOnFailureListener { onFailure() }
        } catch (_: SecurityException) {
            onFailure()
        }
    }

    override fun stop() {
        callback?.let { client.removeLocationUpdates(it) }
        callback = null
    }
}

class ManagerSource(context: Context) : LocationSource {
    override val name = "manager"

    private val manager = context.applicationContext.getSystemService(Context.LOCATION_SERVICE) as LocationManager
    private var listener: LocationListener? = null

    @SuppressLint("MissingPermission")
    override fun start(accuracy: Accuracy, intervalMs: Long, looper: Looper, onFix: (Location) -> Unit, onFailure: () -> Unit) {
        stop()
        val created = object : LocationListener {
            override fun onLocationChanged(location: Location) = onFix(location)

            // Abstract below API 30 (minSdk is 26): must be overridden, or an old phone throws AbstractMethodError
            @Deprecated("Deprecated in API 29")
            override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) = Unit

            override fun onProviderEnabled(provider: String) = Unit

            override fun onProviderDisabled(provider: String) = Unit
        }
        listener = created
        var asked = 0
        val balanced = accuracy == Accuracy.BALANCED && manager.allProviders.contains(LocationManager.NETWORK_PROVIDER)
        val providers = if (balanced) {
            listOf(LocationManager.NETWORK_PROVIDER)
        } else {
            // also a phone without a network provider that stands still: GPS at the longer interval is all it has
            listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER)
        }
        for (provider in providers) {
            try {
                if (manager.allProviders.contains(provider)) {
                    manager.requestLocationUpdates(provider, intervalMs, 0f, created, looper)
                    asked++
                }
            } catch (_: SecurityException) {
                // counted below
            } catch (_: IllegalArgumentException) {
                // the provider does not exist on this phone
            }
        }
        if (asked == 0) onFailure()
    }

    override fun stop() {
        listener?.let { manager.removeUpdates(it) }
        listener = null
    }
}
