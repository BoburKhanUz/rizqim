package uz.rizqim.courier.device

/**
 * Whether the window is kept out of screenshots, screen recordings and the list of recent apps while a customer or
 * money is on the screen (docs/PHASE7_PLAN.md, section 4). [setFlag] sets or clears `FLAG_SECURE`. The Dart side
 * counts the screens (`lib/src/platform/private_screen.dart`); a new activity starts without the flag, and so does a
 * new Dart side.
 */
class PrivateWindow(private val setFlag: (Boolean) -> Unit) {
    private var on = false

    /** Only a plain `false` opens the window again: a missing or broken argument keeps it private. */
    fun ask(asked: Any?) {
        val wanted = asked != false
        if (wanted == on) return
        setFlag(wanted)
        on = wanted
    }
}
