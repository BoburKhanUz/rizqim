package uz.rizqim.partner.alert

/** FCM's delivery priority, as the pure code sees it (`RemoteMessage.getPriority()`). */
enum class PushPriority(val label: String) { HIGH("high"), NORMAL("normal"), UNKNOWN("unknown") }

/**
 * What the phone is doing when a push arrives, one question a read. The handler asks each one by itself and takes
 * the answer that rings when a read throws (a system service that is not there, a vendor's surprise): an unknown
 * state must never be the reason for silence.
 */
interface AlertProbe {
    /**
     * The app is on screen and its Dart side has said that its alarm window is there (docs/PHASE8_PLAN.md 4.2, Q3).
     * Only then the notification stays quiet and [InAppRing] sounds. Unreadable: `false`.
     */
    fun front(): Boolean

    /** Do Not Disturb is on (any interruption filter that suppresses something). Unreadable: `false`. */
    fun dnd(): Boolean

    /**
     * The app's own Do Not Disturb rule is in force (always, in the product). A field-test build can switch it off
     * to record what the system does by itself (4.8); `dnd` is journalled either way. Unreadable: `true`.
     */
    fun dndCheck(): Boolean

    /** This phone uses the fallback: a short foreground service plays the sound (V2). Unreadable: `false`. */
    fun v2(): Boolean

    /** `alarm` or `plain`: the audio path of the ring, V1 and V2 alike. Unreadable: `alarm`. */
    fun path(): String

    /** A phone call is ringing or going on: nothing sounds over it. Unreadable: `false`. */
    fun inCall(): Boolean

    /** The volume of the alarm path, for the in-app ring's state. Unreadable: 1. */
    fun volume(): Int

    /** The screen is locked: written next to a test ring, never acted on. Unreadable: `false`. */
    fun locked(): Boolean

    /** `libflutter.so` is loaded in this process; journalled, never acted on. Unreadable: `false`. */
    fun flutterLoaded(): Boolean
}

/** The answers of [AlertProbe] for one push. */
data class AlertConditions(
    val front: Boolean,
    val dnd: Boolean,
    val dndCheck: Boolean,
    val v2: Boolean,
    val path: String,
    val inCall: Boolean,
    val flutterLoaded: Boolean,
)

/** What became of a notification that should ring. */
data class Posted(
    /** The system shows it: notifications and its channel are on. */
    val shown: Boolean,
    /** It can be heard: shown, the channel still has its importance and a sound, the volume is not at zero. */
    val audible: Boolean,
)

/**
 * One reading of the phone's time, for a journal line and for nothing else: the wall time in ms, the milliseconds
 * since the phone started (sleep included) and which start that was.
 */
data class Stamp(val wall: Long, val sinceBoot: Long, val boot: String)

/**
 * Everything the handler does to the outside world. The Android implementation is [AlertNotifier]; the unit tests
 * record the calls. [tag] names the notification of one alert, so a later call replaces what an earlier one posted.
 */
interface AlertEffects {
    /** V1: the notification that rings by its channel sound, insistently, until it is cancelled or times out. */
    fun postAlarm(tag: String, message: AlertMessage, path: String): Posted

    /**
     * The alert's own visible notification on a channel without sound (it vibrates): V2, where [startRingService]
     * makes the sound (every alert has one, however many ring at once), and any alert during a phone call. `true`:
     * the system shows it.
     */
    fun postCarried(tag: String, message: AlertMessage): Boolean

    /** The same notification without any sound (Do Not Disturb, the app rings by itself, muted on this phone). */
    fun postQuiet(tag: String, message: AlertMessage): Boolean

    /** A `stop`: the quiet, visible notice that takes the alarm's place ("#A12: Ali qabul qildi"). */
    fun postInfo(tag: String, message: AlertMessage): Boolean

    /**
     * V2: the short service plays the sound for [tag] (and goes on playing for the alerts it already plays for);
     * `false` when the system refused to start it.
     */
    fun startRingService(tag: String, message: AlertMessage, path: String): Boolean

    /** [tag] no longer wants the V2 sound; it ends when no alert wants it. */
    fun stopRingService(tag: String)

    /** The person is in the app: every V2 sound ends. Nothing is forgotten: a repeat rings again. */
    fun silenceAll()

    /** The notification of [tag] stays on screen and stops making a sound (muted on this phone). */
    fun quieten(tag: String)

    /** Takes the notification of [tag] away. */
    fun cancel(tag: String)

    /** The alerts whose notification may be sounding now (posted by any process of the app). */
    fun loud(): List<AlertMessage>

    /** Takes every notification of an alert away, the ringing and the quiet ones. */
    fun cancelAll()

    /** A new ring, a test or a stop was handled: the open app hears of it. */
    fun told(message: AlertMessage)
}

/** The journal's `source` of a ring made on the phone itself (the field test). */
const val SOURCE_LOCAL = "local"

/**
 * The phone's rules for an order alert push (docs/PHASE8_PLAN.md 4.2 "Q2", 4.3). Pure: no Android class, no Flutter
 * class, and no time except [now], which is written into the journal and nothing else. Nothing in here compares a
 * time: a phone whose time is an hour off handles every push exactly the same.
 *
 * [handle] never throws, whatever the payload: a push must not crash the messaging service. And an error is never
 * answered with silence: when anything fails on the way to a new ring, a bare alarm is still tried.
 */
class AlertHandler(
    private val seen: SeenStore,
    private val log: ReceiptLog,
    private val effects: AlertEffects,
    private val probe: AlertProbe,
    sound: AppSound,
    private val now: () -> Stamp,
) {
    private val app = InAppRing(sound)

    private var unwritableNoted = false

    /** The outcome written to the journal; `null` when the push was not an order alert at all. */
    @Synchronized
    fun handle(
        data: Map<String, String?>?,
        priority: PushPriority,
        originalPriority: PushPriority,
        source: String,
    ): String? {
        val line = Line(priority, originalPriority, source)
        // Set while a new ring is on its way to a notification: what a bare alarm is posted for after an error
        var ringing: AlertMessage? = null
        // Set once the notification is out: an error after that (the store, the journal) changes nothing of it
        var done: String? = null
        try {
            val parsed = AlertPayload.parse(data)
            if (parsed is ParsedAlert.NotOurs) return null
            line.state = conditions()
            if (parsed is ParsedAlert.Rejected) {
                line.event = parsed.event
                return write(line, parsed.event)
            }
            val message = (parsed as ParsedAlert.Ok).message
            if (message is AlertMessage.Stop) {
                line.event = "stop"
                line.alertId = message.alertId
                seen.stop(message.alertId)
                quietInApp(message.alertId)
                effects.stopRingService(message.alertId)
                if (seen.isSignedOut()) {
                    effects.cancel(message.alertId)
                    return write(line, "signed_out")
                }
                line.shown = effects.postInfo(message.alertId, message)
                val outcome = write(line, "replaced")
                tell(message)
                return outcome
            }
            if (message is AlertMessage.Ring) {
                line.event = "ring"
                line.alertId = message.alertId
                line.seq = message.seq
                line.sentAt = message.sentAt
            } else {
                message as AlertMessage.Test
                line.event = "test"
                line.alertId = AlertPayload.TEST_ID
                line.seq = message.seq
                line.sentAt = message.sentAt
            }
            // Somebody signed out here and the server does not know it yet (no connection then): not their phone now.
            // A ring made on the phone itself is the wish of whoever holds it
            if (source != SOURCE_LOCAL && seen.isSignedOut()) return write(line, "signed_out")
            // The test has no alert of its own and the server numbers it by its own time: only the very same
            // message again is a repeat
            when (seen.check(line.alertId, line.seq, exact = message is AlertMessage.Test)) {
                SeenStore.Admit.STOPPED -> return write(line, "stopped")
                SeenStore.Admit.DUPLICATE -> return write(line, "duplicate")
                SeenStore.Admit.MUTED -> {
                    // Muted on this phone: its notification stays (or comes back), and makes no sound
                    line.shown = effects.postQuiet(line.alertId, message)
                    return write(line, "muted")
                }
                SeenStore.Admit.NEW -> {
                    ringing = message
                    val outcome = ring(line, message, priority)
                    done = outcome
                    ringing = null
                    // Only now: a notification that could not be posted has not used up its number
                    seen.record(line.alertId, line.seq)
                    write(line, outcome)
                    tell(message)
                    return outcome
                }
            }
        } catch (_: Throwable) {
            // Never out of here: the service must survive anything a payload or the system does
            var outcome = done ?: "error"
            val message = ringing
            if (message != null) {
                try {
                    // The fallback service or the in-app ring may have been asked for already: one sound, not two
                    effects.stopRingService(line.alertId)
                    quietInApp(line.alertId)
                } catch (_: Throwable) {
                    // it was not
                }
                try {
                    // The plainest alarm there is: the app's own words, the alarm channel, nothing of the payload
                    outcome = alarm(line, message.bare(), AlertModes.PATH_ALARM)
                    seen.record(line.alertId, line.seq)
                } catch (_: Throwable) {
                    line.shown = false
                    line.audible = false
                    line.v2 = 0
                }
            }
            try {
                write(line, outcome)
            } catch (_: Throwable) {
                // not even the journal
            }
            return outcome
        }
    }

    /**
     * "Ovozni o'chirish" on this phone (4.3): the alert is remembered as muted, so the repeats that are already on
     * their way stay silent, and its notification stays on screen without a sound. The app tells the server
     * separately (`POST /staff/alerts/{id}/mute`). The test has nothing to remember: its ring just ends, but only
     * with the app on the screen: on the locked phone the test is there to be heard.
     */
    @Synchronized
    fun mute(alertId: String) {
        quietInApp(alertId)
        if (alertId == AlertPayload.TEST_ID) {
            if (!read(false) { probe.front() }) return
            effects.stopRingService(alertId)
            effects.cancel(alertId)
            return
        }
        seen.mute(alertId)
        effects.stopRingService(alertId)
        effects.quieten(alertId)
    }

    /**
     * The person tapped or swiped the notification of [alertId] while V2 was playing for it: that sound ends.
     * Nothing is remembered: the alert is still open, and its next repeat rings again.
     */
    @Synchronized
    fun silence(alertId: String) {
        effects.stopRingService(alertId)
    }

    /**
     * The app came to the screen: every V2 sound ends (the person is looking), and the test ring is over. With the
     * alarm window there, the in-app ring takes over what the notifications were ringing for. No alert is stopped by
     * this: an order that is still unanswered rings on.
     */
    @Synchronized
    fun appOpened() {
        takeOver()
        effects.silenceAll()
        effects.cancel(AlertPayload.TEST_ID)
    }

    /** The Dart side's alarm window is there (while the app is on screen): from now on the app itself sounds. */
    @Synchronized
    fun windowReady() = takeOver()

    /**
     * One sound, and no gap: every notification that may be sounding goes quiet and the in-app ring sounds for its
     * alert, until the server's list says otherwise.
     */
    private fun takeOver() {
        if (!read(false) { probe.front() }) return
        for (message in effects.loud()) {
            val tag = message.tag()
            if (tag == AlertPayload.TEST_ID || !app.push(tag, message)) continue
            effects.quieten(tag)
            // The Dart side asks the server about it: a notification may be older than the answer to its order
            tell(message)
        }
        settle()
    }

    /**
     * The app is not on the screen any more (another app, the lock screen, swiped away), or its engine is gone. What
     * it sounded for rings on as a notification: the system plays that whatever becomes of this process, and the
     * server's next repeat follows. Called when [AlertProbe.front] is `false` already.
     */
    @Synchronized
    fun appLeft() {
        if (read(false) { probe.front() }) return
        val open = app.wanted
        app.clear()
        settle()
        for (message in open) handOver(message)
    }

    /** The in-app player cannot play: the notifications ring instead, also with the app on the screen. */
    @Synchronized
    fun soundFailed() {
        val open = app.wanted
        app.fail()
        settle()
        for (message in open) handOver(message)
    }

    /** The server's list of open alerts, from the Dart side. Heard only while the app is in front. */
    @Synchronized
    fun list(ring: List<AlertMessage.Ring>, silent: List<String>): String {
        if (!read(false) { probe.front() }) return app.state
        val fresh = app.list(ring, silent)
        if (app.failed) for (message in fresh) handOver(message) else for (message in ring) effects.quieten(message.alertId)
        for (id in silent) {
            effects.stopRingService(id)
            effects.quieten(id)
        }
        settle()
        return app.state
    }

    /**
     * The alert is over by the server's word: answered here or elsewhere, cancelled, run out ([known]), or only not in
     * its list any more. Its sound ends at once and its notification goes; a known end also silences the repeats that
     * are still on their way.
     */
    @Synchronized
    fun closed(alertId: String, known: Boolean) {
        // A stop push was here first: its notice ("#A12: Ali qabul qildi") stays
        val noticed = seen.isStopped(alertId)
        if (known && alertId != AlertPayload.TEST_ID) seen.stop(alertId)
        quietInApp(alertId)
        effects.stopRingService(alertId)
        if (!noticed) effects.cancel(alertId)
    }

    /**
     * A second went by (only while the in-app ring wants to sound): Do Not Disturb, a call and the volume are looked at
     * again, and so is a notification the system had not listed yet when the app took over.
     */
    @Synchronized
    fun tick() {
        app.tick()
        if (!app.failed) takeOver()
        settle()
    }

    /**
     * Do Not Disturb or a call began or ended while an alarm may be sounding ([PhoneWatch]). What sounds goes quiet and
     * stays on the screen; nothing is remembered, so the server's next repeat is judged by the state it finds.
     */
    @Synchronized
    fun phoneChanged() {
        if (!app.failed) takeOver()
        settle()
        val silent = (read(false) { probe.dnd() } && read(true) { probe.dndCheck() }) || read(false) { probe.inCall() }
        if (!silent) return
        for (message in effects.loud()) {
            effects.stopRingService(message.tag())
            effects.quieten(message.tag())
        }
    }

    /** What the person hears from the open app now ([InAppRing]). */
    @Synchronized
    fun inAppState(): String = app.state

    /**
     * Somebody is signed in, or signed out by hand or by the server. Signed out, a push that still comes (the server
     * could not be told) shows and rings nothing. Nobody ever said: it rings.
     */
    @Synchronized
    fun signedIn(value: Boolean) {
        seen.signedOut(!value)
        if (!value) silenceEverything()
    }

    private fun quietInApp(tag: String) {
        app.drop(tag)
        settle()
    }

    private fun settle() {
        app.settle(
            dnd = read(false) { probe.dnd() } && read(true) { probe.dndCheck() },
            inCall = read(false) { probe.inCall() },
            volume = read(1) { probe.volume() },
        )
    }

    private fun silenceEverything() {
        app.clear()
        settle()
        effects.silenceAll()
        effects.cancelAll()
    }

    /** From the in-app ring to a notification, by the rules of a push; not a delivery, so nothing is journalled. */
    private fun handOver(message: AlertMessage) {
        try {
            val state = conditions()
            val tag = message.tag()
            when {
                state.dnd && state.dndCheck -> effects.postQuiet(tag, message)
                state.inCall -> effects.postCarried(tag, message)
                // V2's service needs a push to start from the background: V1 rings until the next one
                else -> effects.postAlarm(tag, message, state.path)
            }
        } catch (_: Throwable) {
            // the server's next repeat rings
        }
    }

    private fun tell(message: AlertMessage) {
        try {
            effects.told(message)
        } catch (_: Throwable) {
            // the open app reads the list by itself
        }
    }

    /** The server the app talks to, at every start: the memory of another server's alerts is dropped. */
    @Synchronized
    fun server(name: String) {
        seen.enter(name)
    }

    /** Sign-in and sign-out: nothing of the alerts seen before is kept, and nothing of them sounds or is shown. */
    @Synchronized
    fun forget() {
        seen.clear()
        silenceEverything()
    }

    /** A new ring: which notification, and what the journal says about it. */
    private fun ring(line: Line, message: AlertMessage, priority: PushPriority): String {
        val state = line.state
        return when {
            state.dnd && state.dndCheck -> {
                line.shown = effects.postQuiet(line.alertId, message)
                "silent_dnd"
            }
            state.front && inApp(line, message) -> "silent_front"
            state.inCall -> {
                // Never over a call: the notification and its vibration are all there is
                line.shown = effects.postCarried(line.alertId, message)
                "silent_call"
            }
            // A downgraded message cannot start a foreground service (restrictions-bg-start): V1 stays
            state.v2 && priority == PushPriority.HIGH -> {
                line.shown = effects.postCarried(line.alertId, message)
                if (effects.startRingService(line.alertId, message, state.path)) {
                    line.v2 = 1
                    // Whether it is heard is known when the player has started: the service notes `v2_playing`
                    "v2_pending"
                } else {
                    line.v2 = 2
                    alarm(line, message, state.path)
                }
            }
            else -> alarm(line, message, state.path)
        }
    }

    /** The open app sounds for it and the notification is quiet; `false`: its player failed before. */
    private fun inApp(line: Line, message: AlertMessage): Boolean {
        if (!app.push(line.alertId, message)) return false
        line.shown = effects.postQuiet(line.alertId, message)
        settle()
        return true
    }

    private fun alarm(line: Line, message: AlertMessage, path: String): String {
        val posted = effects.postAlarm(line.alertId, message, path)
        line.shown = posted.shown
        line.audible = posted.shown && posted.audible
        return when {
            !posted.shown -> "blocked"
            !posted.audible -> "inaudible"
            else -> "rang"
        }
    }

    private fun conditions() = AlertConditions(
        front = read(false) { probe.front() },
        dnd = read(false) { probe.dnd() },
        dndCheck = read(true) { probe.dndCheck() },
        v2 = read(false) { probe.v2() },
        path = read(AlertModes.PATH_ALARM) { probe.path() },
        inCall = read(false) { probe.inCall() },
        flutterLoaded = read(false) { probe.flutterLoaded() },
    )

    private inline fun <T> read(ringing: T, question: () -> T): T = try {
        question()
    } catch (_: Throwable) {
        ringing
    }

    /** Everything of one journal line that is known so far. */
    private class Line(val priority: PushPriority, val originalPriority: PushPriority, val source: String) {
        var event = "bad"
        var alertId = ""
        var seq = 0L
        var sentAt = ""
        var shown = false
        var audible = false
        var v2 = 0
        var state = AlertConditions(false, false, true, false, "", false, false)
    }

    private fun write(line: Line, outcome: String): String {
        val stamp = now()
        log.add(
            Receipt(
                receivedAt = stamp.wall,
                sinceBoot = stamp.sinceBoot,
                boot = stamp.boot,
                event = line.event,
                alertId = line.alertId,
                seq = line.seq,
                outcome = outcome,
                shown = line.shown,
                audible = line.audible,
                priority = line.priority.label,
                originalPriority = line.originalPriority.label,
                dnd = line.state.dnd,
                front = line.state.front,
                path = line.state.path,
                v2 = line.v2,
                flutter = line.state.flutterLoaded,
                sentAt = line.sentAt,
                source = line.source,
            ),
        )
        // The locked-screen test of the health list: whether the screen really was locked
        if (line.event == "test" && line.source == "fcm") {
            note(stamp, if (read(false) { probe.locked() }) "test_locked" else "test_unlocked", line.alertId, line.seq)
        }
        if (seen.takeWriteFailure() && !unwritableNoted) {
            // Once a process: the phone still answers from memory, but a killed process would ring a repeat again
            // (a failed write of a mute or of a sign-in waits in the store's flag for the next push's line)
            unwritableNoted = true
            note(stamp, "seen_unwritable")
        }
        return outcome
    }

    private fun note(stamp: Stamp, text: String, alertId: String = "", seq: Long = 0) {
        log.note(stamp, text, alertId, seq)
    }
}

/** The name of the alert's notification. */
fun AlertMessage.tag(): String = when (this) {
    is AlertMessage.Ring -> alertId
    is AlertMessage.Stop -> alertId
    is AlertMessage.Test -> AlertPayload.TEST_ID
}

/** The message with the app's own words: what is shown when the server's words could not be. */
private fun AlertMessage.bare(): AlertMessage = when (this) {
    is AlertMessage.Ring -> copy(title = "", body = "")
    is AlertMessage.Stop -> copy(title = "", body = "")
    is AlertMessage.Test -> copy(title = "", body = "")
}

/** How this phone rings: the three switches of the field test, as they are in force. */
data class AlertModes(
    /** `alarm` or `plain`. */
    val path: String,
    /** `on`, `off`, `auto` (by the model list). */
    val v2Mode: String,
    val dndCheck: Boolean,
) {
    companion object {
        const val PATH_ALARM = "alarm"
        const val PATH_PLAIN = "plain"
    }
}

/** Durations the system counts for us (a notification's timeout, a delayed message): no time of ours is read. */
object AlertLimits {
    /** docs/PHASE8_PLAN.md 4.2: V2 plays "ko'pi bilan 40 s". The server's next repeat (30 s) starts it again. */
    const val MAX_RING_MS = 40_000L

    /** No V1 ring outlives its alert by more than this (4.2: TTL 30 s + 45 s). */
    const val RING_TIMEOUT_MS = 45_000L

    /** "#A12: Ali qabul qildi" is read at a glance and then is only clutter. */
    const val STOP_NOTICE_MS = 2 * 60_000L

    /** No alert is open for longer (4.2): a notice that was made quiet does not stay for an order long answered. */
    const val QUIET_NOTICE_MS = 10 * 60_000L

    /** The wake lock of the V2 player lets go by itself a little after the longest ring, whatever happened. */
    const val WAKE_LOCK_MS = MAX_RING_MS + 5_000L
}

/** Which phones use the fallback service (V2) without being told, and the other small decisions about a phone. */
object AlertModels {
    /**
     * Empty until the field test H0-T has run (docs/PHASE8_PLAN.md 4.8: "V1 o'tgan model V1 da qoladi; o'tmagani V2
     * ga"): entries are `manufacturer/model` in lower case, a trailing `*` matches a prefix. Wave H1-A4 fills it.
     */
    val v2Models: List<String> = emptyList()

    fun usesV2(manufacturer: String?, model: String?, list: List<String> = v2Models): Boolean {
        val name = "${manufacturer.orEmpty().trim().lowercase()}/${model.orEmpty().trim().lowercase()}"
        return list.any { entry ->
            if (entry.endsWith("*")) name.startsWith(entry.dropLast(1)) else name == entry
        }
    }

    /** Do Not Disturb as the app reads it: every filter that suppresses something. `0` (unknown) and `1` (all) ring. */
    fun isDnd(interruptionFilter: Int): Boolean = interruptionFilter in 2..4

    /**
     * Whether a notification posted now makes a sound: notifications are on, the channel still interrupts
     * (`IMPORTANCE_DEFAULT` = 3 or more; the user can lower it), it still has a sound (the user can take it away),
     * and the volume of its audio path is above zero.
     */
    fun audible(notificationsOn: Boolean, importance: Int?, hasSound: Boolean, volume: Int): Boolean =
        notificationsOn && importance != null && importance >= 3 && hasSound && volume > 0

    /**
     * The switches in force. Only a build labelled `field-test` reads the stored ones; every other build rings the
     * product's way whatever the preferences hold (a field-test build was installed before, the file was edited).
     */
    fun modes(fieldTest: Boolean, path: String?, v2: String?, dndCheck: Boolean?): AlertModes {
        if (!fieldTest) return AlertModes(AlertModes.PATH_ALARM, "auto", true)
        return AlertModes(
            path = if (path == AlertModes.PATH_PLAIN) AlertModes.PATH_PLAIN else AlertModes.PATH_ALARM,
            v2Mode = if (v2 == "on" || v2 == "off") v2 else "auto",
            dndCheck = dndCheck ?: true,
        )
    }
}
