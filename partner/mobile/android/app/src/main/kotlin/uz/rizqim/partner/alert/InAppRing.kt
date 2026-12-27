package uz.rizqim.partner.alert

/** What the in-app ring does to the phone ([AppRinger]; the unit tests record it). */
interface AppSound {
    /** The looping sound starts (again: nothing changes). A failure is told later: [AlertHandler.soundFailed]. */
    fun play()

    fun stop()

    /** While `true` [AlertHandler.tick] is called once a second. */
    fun watch(on: Boolean)

    /** What the person can hear now, for the alarm window: one of [InAppRing]'s states. */
    fun told(state: String)
}

/**
 * The ring of the open app (docs/PHASE8_PLAN.md 4.2, Q3): which alerts it sounds for, and whether it sounds. Pure, no
 * lock of its own: only [AlertHandler] touches it, under the handler's lock, so a push and the app leaving the screen
 * can never each think the other one rings.
 *
 * An alert is in one of three places:
 * * [listed]: the Dart side's word, from the server's list of open alerts. The list is the truth: it replaces what it
 *   said before, however often.
 * * [pushed]: a push (or a notification that was ringing when the app came to the screen) the list has not spoken
 *   about yet, or an alert of another store, which this account's list never has. It sounds as long as a notification
 *   would, [PUSH_TICKS], so a list that cannot be read never means silence; the list or [drop] ends it.
 * * [quiet]: the list has it and it must not be heard here (muted, its "accept" is on the way): a push of it is taken
 *   and not sounded.
 *
 * One sound, however many alerts. None in Do Not Disturb and none during a phone call; both are looked at every
 * second, so the sound comes back by itself.
 */
class InAppRing(private val sound: AppSound) {
    private val listed = LinkedHashMap<String, AlertMessage>()
    private val pushed = LinkedHashMap<String, Pushed>()
    private val quiet = HashSet<String>()
    /** Its player cannot play, until the app leaves the screen: the notifications ring. */
    var failed = false
        private set
    private var playing = false
    private var watching = false

    var state = OFF
        private set

    private class Pushed(val message: AlertMessage, var ticks: Int)

    /** The alerts it sounds for, the listed first. */
    val wanted: List<AlertMessage>
        get() = listed.values + pushed.filterKeys { it !in listed }.values.map { it.message }

    /** `false`: it cannot sound (the player failed): the notification has to. */
    fun push(tag: String, message: AlertMessage): Boolean {
        if (failed) return false
        if (tag in quiet || tag in listed) return true
        pushed.remove(tag)
        pushed[tag] = Pushed(message, PUSH_TICKS)
        return true
    }

    /**
     * The server's list, as the Dart side reads it: [ring] sounds, [silent] is open and must not be heard here. The
     * answer: what was not listed before.
     */
    fun list(ring: List<AlertMessage.Ring>, silent: Collection<String>): List<AlertMessage.Ring> {
        val fresh = ring.filter { it.alertId !in listed }
        listed.clear()
        for (message in ring) listed[message.alertId] = message
        quiet.clear()
        quiet.addAll(silent)
        for (tag in ring.map { it.alertId } + silent) pushed.remove(tag)
        return fresh
    }

    /** [tag] is over, or muted: whoever wanted it. */
    fun drop(tag: String) {
        listed.remove(tag)
        pushed.remove(tag)
    }

    /** The app left the screen, or nobody is signed in. A player that failed gets another try next time. */
    fun clear() {
        listed.clear()
        pushed.clear()
        quiet.clear()
        failed = false
    }

    /** The player cannot play. What it sounded for has to ring in another way: [wanted] before this call. */
    fun fail() {
        pushed.clear()
        failed = true
    }

    /** A second went by. */
    fun tick() {
        val over = pushed.filterValues { --it.ticks <= 0 }.keys.toList()
        for (tag in over) pushed.remove(tag)
    }

    /** Starts or stops the sound, by what is wanted and what the phone is doing. */
    fun settle(dnd: Boolean, inCall: Boolean, volume: Int) {
        val any = !failed && (listed.isNotEmpty() || pushed.isNotEmpty())
        val next = when {
            failed -> FAILED
            !any -> OFF
            dnd -> DND
            inCall -> CALL
            volume <= 0 -> VOLUME
            else -> PLAYING
        }
        // At volume zero it plays: the person turns the volume up and hears it at once
        val play = next == PLAYING || next == VOLUME
        if (any != watching) {
            watching = any
            sound.watch(any)
        }
        if (play != playing) {
            playing = play
            if (play) sound.play() else sound.stop()
        }
        if (next != state) {
            state = next
            sound.told(next)
        }
    }

    companion object {
        const val OFF = "off"
        const val PLAYING = "playing"
        const val DND = "dnd"
        const val CALL = "call"
        const val VOLUME = "volume"
        const val FAILED = "failed"

        /** Seconds a push sounds without the list's word: as long as its notification would ([AlertLimits.RING_TIMEOUT_MS]). */
        const val PUSH_TICKS = 45
    }
}
