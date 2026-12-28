package uz.rizqim.partner.alert

/**
 * "The app is in front" (docs/PHASE8_PLAN.md 4.2, Q3): the one case in which an alert notification stays quiet,
 * because the app rings by itself and two sounds must not play.
 *
 * Both halves are needed. [visible] alone is not enough: an app on screen whose Dart side has not loaded yet, crashed
 * or has no alarm window would leave the person with a sound and nothing to press. So the Dart side says explicitly
 * that its window is there ([inAppRinger], set through the channel) and the flag is taken back when its engine goes
 * away. Whoever changes either half tells the handler afterwards (`appOpened`, `windowReady`, `appLeft`). A process
 * started by a push has no activity: both stay false and the notification rings.
 */
object AppFront {
    /** The activity is started (between onStart and onStop). */
    @Volatile
    var visible: Boolean = false

    /** The Dart side has an alarm window over the app: the app sounds by itself ([InAppRing]). */
    @Volatile
    var inAppRinger: Boolean = false

    val front: Boolean
        get() = visible && inAppRinger
}
