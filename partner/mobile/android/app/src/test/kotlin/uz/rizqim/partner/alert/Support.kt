package uz.rizqim.partner.alert

import java.io.File

/** Records what the handler asked of the outside world; the notification of a tag is the last thing posted to it. */
class FakeEffects : AlertEffects {
    data class Shown(val kind: String, val title: String, val body: String, val path: String = "")

    /** What is on screen now, by tag: `alarm` (ringing), `carried` (V2: silent itself, the service rings), `quiet`, `info`. */
    val shown = LinkedHashMap<String, Shown>()
    val calls = ArrayList<String>()

    /** Every notification ever posted, also the ones a later one replaced. */
    val history = ArrayList<Shown>()

    /** Every message handed over, whole: what a notification could have been built from. */
    val extras = ArrayList<String>()

    /** The alerts the V2 service is ringing for, oldest first; empty: no service. */
    val wanted = LinkedHashSet<String>()
    val serviceRunning: Boolean get() = wanted.isNotEmpty()
    var serviceStarts = 0

    /** The sound path each service start was asked with. */
    val servicePaths = ArrayList<String>()

    /** The system refuses the foreground service (a downgraded push, a restricted app). */
    var refuseService = false

    /** Notifications or the channel are switched off: nothing is shown. */
    var blocked = false

    /** The channel was lowered, lost its sound, or the volume is at zero: shown, not heard. */
    var muffled = false

    /** Something inside the system throws, every time. */
    var explode = false

    /** The next this many posts throw, the ones after work. */
    var explodeTimes = 0

    private fun post(kind: String, tag: String, message: AlertMessage, path: String = ""): Boolean {
        if (explode) throw IllegalStateException("system")
        if (explodeTimes > 0) {
            explodeTimes--
            throw IllegalStateException("system once")
        }
        calls.add("$kind:$tag")
        shown[tag] = Shown(kind, message.title, message.body, path)
        history.add(shown.getValue(tag))
        extras.add(message.toString())
        return !blocked
    }

    override fun postAlarm(tag: String, message: AlertMessage, path: String): Posted {
        val visible = post("alarm", tag, message, path)
        return Posted(visible, visible && !muffled)
    }

    override fun postCarried(tag: String, message: AlertMessage): Boolean = post("carried", tag, message)

    override fun postQuiet(tag: String, message: AlertMessage): Boolean = post("quiet", tag, message)

    override fun postInfo(tag: String, message: AlertMessage): Boolean = post("info", tag, message)

    override fun startRingService(tag: String, message: AlertMessage, path: String): Boolean {
        calls.add("service:$tag")
        if (refuseService) return false
        wanted.add(tag)
        servicePaths.add(path)
        serviceStarts++
        return true
    }

    override fun stopRingService(tag: String) {
        calls.add("service_stop:$tag")
        wanted.remove(tag)
    }

    override fun silenceAll() {
        calls.add("silence_all")
        wanted.clear()
    }

    override fun quieten(tag: String) {
        calls.add("quieten:$tag")
        val current = shown[tag] ?: return
        shown[tag] = current.copy(kind = "quiet", path = "")
    }

    override fun cancel(tag: String) {
        calls.add("cancel:$tag")
        shown.remove(tag)
    }

    /** Every shown alarm or carried notification, as the system lists them. */
    override fun loud(): List<AlertMessage> = shown.filterValues { it.kind == "alarm" || it.kind == "carried" }.map { (tag, s) ->
        if (tag == "test") {
            AlertMessage.Test(0, s.title, s.body, "")
        } else {
            AlertPayload.listed(tag, "", "", s.title, s.body)!!
        }
    }

    override fun cancelAll() {
        calls.add("cancel_all")
        shown.clear()
    }

    /** What the open app was told of. */
    val told = ArrayList<AlertMessage>()

    override fun told(message: AlertMessage) {
        told.add(message)
    }

    /** Tags whose notification is making a sound right now. */
    fun ringing(): Set<String> = shown.filterValues { it.kind == "alarm" }.keys
}

/** The in-app player: what it was asked for. */
class FakeSound : AppSound {
    var playing = false
    var starts = 0
    var watched = false
    val states = ArrayList<String>()

    override fun play() {
        check(!playing) { "started twice" }
        playing = true
        starts++
    }

    override fun stop() {
        playing = false
    }

    override fun watch(on: Boolean) {
        watched = on
    }

    override fun told(state: String) {
        states.add(state)
    }
}

/** A phone: its two files, its state, clocks that can be moved, and the handler over them. */
class Phone(val dir: File, var clock: Long = 1_800_000_000_000L) {
    val seenFile = File(dir, "alert/seen.txt")
    val logFile = File(dir, "alert/receipts.txt")
    var front = false
    var dnd = false
    var dndCheck = true
    var v2 = false
    var path = "alarm"
    var flutter = false
    var inCall = false
    var volume = 5
    var locked = false

    /** Milliseconds since the phone started, and which start it is. */
    var sinceBoot = 86_400_000L
    var boot = "7"

    /** Names of the condition reads that throw (`front`, `dnd`, `dndCheck`, `v2`, `path`, `inCall`, `flutter`). */
    val broken = HashSet<String>()
    var effects = FakeEffects()
    var sound = FakeSound()
    var handler = build()

    private fun <T> read(name: String, value: T): T {
        if (name in broken) throw IllegalStateException(name)
        return value
    }

    private fun build() = AlertHandler(
        seen = SeenStore(seenFile),
        log = ReceiptLog(logFile),
        effects = effects,
        probe = object : AlertProbe {
            override fun front() = read("front", front)
            override fun dnd() = read("dnd", dnd)
            override fun dndCheck() = read("dndCheck", dndCheck)
            override fun v2() = read("v2", v2)
            override fun path() = read("path", path)
            override fun inCall() = read("inCall", inCall)
            override fun volume() = read("volume", volume)
            override fun locked() = read("locked", locked)
            override fun flutterLoaded() = read("flutter", flutter)
        },
        sound = sound,
        now = { Stamp(clock, sinceBoot, boot) },
    )

    /** The process was killed and a push started a new one: nothing in memory survives, the files do. */
    fun restart() {
        effects = FakeEffects()
        sound = FakeSound()
        handler = build()
    }

    /** The app comes to the screen, with its alarm window there. */
    fun open() {
        front = true
        handler.appOpened()
    }

    /** The app leaves the screen: another app, the lock screen, a swipe out of the recents. */
    fun leave() {
        front = false
        handler.appLeft()
    }

    /** How many sounds the person hears now. */
    fun sounds(): Int = (if (sound.playing) 1 else 0) + (if (effects.ringing().isNotEmpty() || effects.serviceRunning) 1 else 0)

    fun push(
        data: Map<String, String?>?,
        priority: PushPriority = PushPriority.HIGH,
        original: PushPriority = PushPriority.HIGH,
        source: String = "fcm",
    ): String? = handler.handle(data, priority, original, source)

    fun lines(): List<List<String>> =
        ReceiptLog(logFile).read().split('\n').filter { it.endsWith(";.") }.map { it.split(';') }

    fun receipts(): List<List<String>> = lines().filter { it[0] == "R" }

    fun notes(): List<List<String>> = lines().filter { it[0] == "N" }

    /** The receipt lines without the phone's wall clock (the second field). */
    fun receiptsWithoutTime(): List<String> = receipts().map { (it.take(1) + it.drop(2)).joinToString(";") }
}

private val FIELDS = listOf(
    "R", "receivedAt", "sinceBoot", "boot", "event", "alertId", "seq", "outcome", "shown", "audible", "priority",
    "originalPriority", "dnd", "front", "path", "v2", "flutter", "sentAt", "source", ".",
)

/** A field of a receipt line by its name. */
fun List<String>.f(name: String): String {
    check(size == FIELDS.size) { "a receipt line has ${FIELDS.size} fields, this one $size" }
    return this[FIELDS.indexOf(name).also { check(it >= 0) { name } }]
}

fun List<String>.f(vararg names: String): List<String> = names.map { f(it) }

/** Lets through and remembers in one step, as the handler does when the notification could be posted. */
fun SeenStore.admit(alertId: String, seq: Long, exact: Boolean = false): SeenStore.Admit =
    check(alertId, seq, exact).also { if (it == SeenStore.Admit.NEW) record(alertId, seq) }

fun ring(id: String, seq: Long, vararg extra: Pair<String, String>): Map<String, String?> = mapOf(
    "type" to "order_alert",
    "event" to "ring",
    "alert_id" to id,
    "seq" to seq.toString(),
    "order_uuid" to "0b9c2f6e-1d2a-4c3b-9e8f-a1b2c3d4e5f6",
    "short_code" to "A12",
    "store_id" to "7",
    "branch_id" to "3",
    "kind" to "accept",
    "title" to "Yangi buyurtma #A12",
    "body" to "Chilonzor filiali · yetkazish",
    "sent_at" to "2026-12-27T10:15:00+05:00",
) + extra

/** An open alert of the server's list. */
fun open(id: String): AlertMessage.Ring = AlertPayload.listed(id, "0b9c2f6e-1d2a-4c3b-9e8f-a1b2c3d4e5f6", "7", "Yangi buyurtma #A$id", "Chilonzor")!!

fun stop(id: String, vararg extra: Pair<String, String>): Map<String, String?> = mapOf(
    "type" to "order_alert",
    "event" to "stop",
    "alert_id" to id,
    "reason" to "accepted",
    "title" to "#A12",
    "body" to "#A12: Ali qabul qildi",
) + extra

fun test(seq: Long): Map<String, String?> = mapOf(
    "type" to "order_alert",
    "event" to "test",
    "seq" to seq.toString(),
    "title" to "Sinov signali",
    "body" to "Eshitilsa, ilovada \"Eshitdim\" ni bosing",
    "sent_at" to "2026-12-27T10:16:00+05:00",
)
