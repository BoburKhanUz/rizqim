package uz.rizqim.partner.alert

import android.content.Context
import android.os.Build
import uz.rizqim.partner.R

/**
 * How this phone rings, kept natively because the messaging service reads it in a process where no Dart code runs.
 * Plain flags, nothing secret, nothing of an order.
 *
 * * `path`: `alarm` (the default: the alarm audio path, rings in silent and vibrate mode) or `plain` (the ordinary
 *   notification path). The field test measures both (docs/PHASE8_PLAN.md 4.8); the owner's answer to Q5 is `alarm`.
 * * `v2`: `on` / `off` force the fallback service; unset follows the model list ([AlertModels]).
 * * `dnd_check`: the app's own Do Not Disturb check.
 *
 * The three are switches of the field test. They exist only in a build labelled `field-test` (the dart-define
 * `RIZQIM_BUILD_LABEL`, which `android/app/build.gradle.kts` turns into the resource `alert_field_test`): every other
 * build neither stores a value nor reads a stored one ([AlertModels.modes]) and rings the product's way.
 */
class AlertSettings(context: Context) {
    private val app = context.applicationContext
    private val prefs = app.getSharedPreferences("partner_alert", Context.MODE_PRIVATE)

    /** This build is the field test's. */
    val fieldTest: Boolean = app.resources.getBoolean(R.bool.alert_field_test)

    private fun modes(): AlertModes = AlertModels.modes(
        fieldTest,
        prefs.getString(KEY_PATH, null),
        prefs.getString(KEY_V2, null),
        if (prefs.contains(KEY_DND)) prefs.getBoolean(KEY_DND, true) else null,
    )

    var path: String
        get() = modes().path
        set(value) {
            if (!fieldTest) return
            prefs.edit().putString(KEY_PATH, if (value == AlertModes.PATH_PLAIN) value else AlertModes.PATH_ALARM).apply()
        }

    /** `on`, `off`, or `auto` (by the model list). */
    var v2Mode: String
        get() = modes().v2Mode
        set(value) {
            if (!fieldTest) return
            val edit = prefs.edit()
            if (value == "on" || value == "off") edit.putString(KEY_V2, value) else edit.remove(KEY_V2)
            edit.apply()
        }

    val v2: Boolean
        get() = when (v2Mode) {
            "on" -> true
            "off" -> false
            else -> AlertModels.usesV2(Build.MANUFACTURER, Build.MODEL)
        }

    var dndCheck: Boolean
        get() = modes().dndCheck
        set(value) {
            if (!fieldTest) return
            prefs.edit().putBoolean(KEY_DND, value).apply()
        }

    private companion object {
        const val KEY_PATH = "path"
        const val KEY_V2 = "v2"
        const val KEY_DND = "dnd_check"
    }
}
