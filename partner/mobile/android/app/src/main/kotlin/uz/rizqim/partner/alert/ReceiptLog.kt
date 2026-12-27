package uz.rizqim.partner.alert

import java.io.File
import java.io.FileOutputStream
import java.io.IOException
import java.io.RandomAccessFile

/** One alert push as the phone handled it: the measurement of docs/PHASE8_PLAN.md 4.7 and 4.8. */
data class Receipt(
    /** The phone's wall clock when the push arrived, in ms. Written for the measurement; never compared. */
    val receivedAt: Long,
    /**
     * Milliseconds since the phone started, sleep included, and which start it was. The wall clock can be wrong or
     * be moved; this one only counts. The app turns it into the server's time when it reads the journal
     * (partner_data: TimeFix); the phone itself never compares it.
     */
    val sinceBoot: Long,
    val boot: String,
    /** `ring`, `stop`, `test`, `bad` (an order alert the phone could not read), `unknown` (an unknown event). */
    val event: String,
    val alertId: String,
    val seq: Long,
    /**
     * `rang` (posted, shown and audible); `inaudible` (shown, but the channel was lowered or has no sound, or the
     * volume is at zero); `blocked` (notifications or the channel are off: nothing was shown); `v2_pending` (the
     * fallback service was started: a `v2_playing` note follows once its player really plays); `silent_dnd`,
     * `silent_front`, `silent_call` (shown without sound, on purpose); `duplicate`, `stopped` (a ring that was
     * dropped); `muted` (a ring of an alert muted on this phone: its quiet notification stays); `replaced` (a stop:
     * the alarm became the quiet notice); `signed_out` (nobody is signed in here any more: nothing shown); `bad`, `unknown`, `error`.
     */
    val outcome: String,
    /** A notification was posted and the system shows it (notifications and the channel are on). */
    val shown: Boolean,
    /** The notification could be heard when it was posted (V1). For V2 the `v2_playing` note says it. */
    val audible: Boolean,
    /** `high`, `normal`, `unknown`: as delivered. A difference from [originalPriority] is FCM's deprioritisation. */
    val priority: String,
    val originalPriority: String,
    val dnd: Boolean,
    val front: Boolean,
    /** `alarm` or `plain`: which sound channel this phone is set to. */
    val path: String,
    /** The fallback service: 0 not asked for, 1 started, 2 refused by the system (the channel sound rang instead). */
    val v2: Int,
    /** `libflutter.so` was loaded in the process: 0 proves the alert was handled without the Flutter engine. */
    val flutter: Boolean,
    /** The server's `sent_at`, as sent. For the measurement only. */
    val sentAt: String,
    /** `fcm`, or `local` for a ring the field-test screen made itself (never counted as a delivery). */
    val source: String,
)

/**
 * The receipt journal (docs/PHASE8_PLAN.md 4.2 "qabul jurnali", section 3 "Telefondagi ma'lumot": ids, counters and
 * times only). Written by the messaging service itself, so it goes on with the app swiped away; the app reads it
 * when it is opened and, from wave H1, sends it to `POST /staff/alerts/receipts`.
 *
 * One receipt a line, `;` separated, ending with `;.` so that a cut line is recognised:
 * `R;receivedAt;sinceBoot;boot;event;alertId;seq;outcome;shown;audible;priority;originalPriority;dnd;front;path;v2;flutter;sentAt;source;.`
 * and `N;t;sinceBoot;boot;note;alertId;seq;.` for something that happened after the receipt was written
 * (`v2_playing`, `v2_silenced`, `v2_refused`, `v2_failed`, `v2_timeout`, `v2_volume0`, `v2_in_call`; `test_locked`, `test_unlocked`: the screen when a test came) or that belongs
 * to no push (`seen_unwritable`).
 *
 * A line is a piece between line ends that closes with `;.` ([countLines]); the Dart side counts the same way
 * (partner_data: `ReceiptJournal.countLines`), so "drop the first n lines" means the same lines on both sides.
 *
 * When the file passes [maxBytes] the older half is dropped: the newest measurement is the one that matters. Every
 * method swallows I/O errors: a full disk must never stop an alert.
 */
class ReceiptLog(private val file: File, private val maxBytes: Long = 256L * 1024) {
    /**
     * Lines that the halving took since the last [removeFirst]: the count the app brings was made before it, or the
     * lines behind them, never sent, would go in their place. Too high (the app read the journal after the halving), a
     * few lines are sent twice, which the server takes as one.
     */
    private var halved = 0

    @Synchronized
    fun add(r: Receipt): Boolean = append(
        listOf(
            "R", r.receivedAt.toString(), r.sinceBoot.toString(), clean(r.boot), clean(r.event), clean(r.alertId),
            r.seq.toString(), clean(r.outcome), flag(r.shown), flag(r.audible), clean(r.priority),
            clean(r.originalPriority), flag(r.dnd), flag(r.front), clean(r.path), r.v2.toString(), flag(r.flutter),
            clean(r.sentAt), clean(r.source),
        ).joinToString(";"),
    )

    /** [alertId] and [seq] name the receipt the note belongs to; empty and 0 when it belongs to none. */
    @Synchronized
    fun note(at: Stamp, note: String, alertId: String = "", seq: Long = 0): Boolean =
        append("N;${at.wall};${at.sinceBoot};${clean(at.boot)};${clean(note)};${clean(alertId)};$seq")

    @Synchronized
    fun read(): String = try {
        if (file.exists()) file.readText(Charsets.UTF_8) else ""
    } catch (_: IOException) {
        ""
    } catch (_: SecurityException) {
        ""
    }

    /** Drops the first [count] complete lines (the ones the server has taken). */
    @Synchronized
    fun removeFirst(count: Int) {
        if (count <= 0) return
        rewrite(whole(read()).drop((count - halved).coerceAtLeast(0)))
        halved = 0
    }

    @Synchronized
    fun clear() {
        halved = 0
        try {
            file.delete()
            File(file.path + ".tmp").delete()
        } catch (_: SecurityException) {
            // nothing to do
        }
    }

    private fun append(line: String): Boolean = try {
        file.parentFile?.mkdirs()
        if (file.length() >= maxBytes) {
            val lines = whole(file.readText(Charsets.UTF_8))
            val gone = lines.size / 2 + 1
            rewrite(lines.drop(gone))
            halved += gone
        }
        // A line cut by a killed process must stay alone, so that it is recognised as cut
        val prefix = if (endsWithNewline()) "" else "\n"
        FileOutputStream(file, true).use { it.write("$prefix$line;.\n".toByteArray(Charsets.UTF_8)) }
        true
    } catch (_: IOException) {
        false
    } catch (_: SecurityException) {
        false
    }

    private fun endsWithNewline(): Boolean {
        val length = file.length()
        if (length == 0L) return true
        RandomAccessFile(file, "r").use { raf ->
            raf.seek(length - 1)
            return raf.read() == '\n'.code
        }
    }

    private fun rewrite(lines: List<String>) {
        try {
            val tmp = File(file.path + ".tmp")
            FileOutputStream(tmp).use { out ->
                val text = StringBuilder()
                for (line in lines) text.append(line).append('\n')
                out.write(text.toString().toByteArray(Charsets.UTF_8))
                out.fd.sync()
            }
            if (!tmp.renameTo(file)) {
                file.delete()
                if (!tmp.renameTo(file)) throw IOException("rename")
            }
            SeenStore.syncDirectory(file.parentFile)
        } catch (_: IOException) {
            // the journal keeps its old content
        } catch (_: SecurityException) {
            // the same
        }
    }

    private fun flag(value: Boolean): String = if (value) "1" else "0"

    /**
     * A field is letters, digits and `_ - : . + T Z` only: nothing that could end a field or a line, and nothing
     * free-form. Whatever reaches the journal has passed [AlertPayload]'s patterns already; this is the second lock.
     */
    private fun clean(value: String): String =
        value.filter { it in 'a'..'z' || it in 'A'..'Z' || it in '0'..'9' || it in "_-:.+" }.take(48)

    companion object {
        /** The complete lines of [text], in order: the ones that close with `;.`. */
        fun whole(text: String): List<String> = text.split('\n').filter { it.endsWith(";.") }

        /** How many lines [text] holds, as [removeFirst] counts them. */
        fun countLines(text: String): Int = whole(text).size
    }
}
