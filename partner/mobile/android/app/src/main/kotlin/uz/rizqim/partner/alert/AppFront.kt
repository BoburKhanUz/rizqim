package uz.rizqim.partner.alert

/**
 * "The app is in front" (docs/PHASE8_PLAN.md 4.2, Q3): the one case in which an alert notification stays quiet,
 * because the app rings by itself and two sounds must not play.
 *
 * Both halves are needed. [visible] alone is not enough: an app on screen whose Dart side does not ring (it has not
 * loaded yet, it crashed, or this build has no in-app ring at all, as wave H0) would turn an order into silence.
 * So the Dart side says explicitly that it rings ([inAppRinger], set through [AlertChannel]) and the flag is taken
 * back whenever the activity stops being visible or its engine goes away. A process started by a push has no
 * activity: both stay false and the notification rings.
 */
object AppFront {
    /** The activity is started (between onStart and onStop). */
    @Volatile
    var visible: Boolean = false

    /** The Dart side has promised to ring for open alerts while it is on screen. */
    @Volatile
    var inAppRinger: Boolean = false

    val front: Boolean
        get() = visible && inAppRinger
}
