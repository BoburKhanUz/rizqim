package uz.rizqim.courier.track

import java.io.File
import java.io.FileOutputStream
import java.io.IOException

/**
 * The field test's journal (docs/PHASE7_PLAN.md 3.1, K0-T): what the service did, one event a line, written by the
 * service itself so that it goes on with the app swiped away. The test screen reads the whole text and computes the
 * numbers. No coordinate is ever written here: a point is its time and accuracy only.
 *
 * Lines (`;` separated, each ends with `;.` so a cut line is recognised):
 * * `S;t;kind[;scenario;attempt]` - `start` (a new run; it names the row of the table and the attempt it measures),
 *   `stop`, `refused` (the system did not let the service start), `task_removed` (the app was swiped away or
 *   cleared from recent apps and the service lived on), `resume` (the app was reopened with the service gone),
 *   `alive` (the app was reopened and the service was still there), `expired` (a forgotten test ended by itself);
 * * `P;t;acc;kept` - a fix (accuracy in metres; kept 1/0 by the sampling rules);
 * * `C;t;acc` - a fix too coarse for a map (over 100 m; accuracy in metres), used for the wake-up only;
 * * `G;t;regime` - the regime from here on (`paused` to `active` is the wake-up the field test measures);
 * * `R;t;ok;status;ms` - an HTTPS request (ok 1/0);
 * * `M;t;pssKb` - memory of the process;
 * * `B;t;level;charging;saver;screen` - battery percent, charging 1/0, battery saver 1/0, screen on 1/0.
 */
class EventLog(private val file: File, private val maxBytes: Long = 2L * 1024 * 1024) {
    fun start(t: Long, kind: String, vararg labels: String) =
        append((listOf("S", t.toString(), kind) + labels.map(::clean)).joinToString(";"))

    fun point(t: Long, accuracyM: Float, kept: Boolean) =
        append("P;$t;${accuracyM.toInt()};${if (kept) 1 else 0}")

    fun coarse(t: Long, accuracyM: Float) = append("C;$t;${minOf(accuracyM, 100_000f).toInt()}")

    fun regime(t: Long, regime: Regime) = append("G;$t;${regime.name.lowercase()}")

    fun request(t: Long, ok: Boolean, status: Int, millis: Long) =
        append("R;$t;${if (ok) 1 else 0};$status;$millis")

    fun memory(t: Long, pssKb: Long) = append("M;$t;$pssKb")

    fun battery(t: Long, level: Int, charging: Boolean, saver: Boolean, screenOn: Boolean) =
        append("B;$t;$level;${if (charging) 1 else 0};${if (saver) 1 else 0};${if (screenOn) 1 else 0}")

    /** A label is letters, digits, `_` and `-` only: nothing that could end a field or a line. */
    private fun clean(label: String): String = label.filter { it.isLetterOrDigit() || it == '_' || it == '-' }.take(32)

    fun read(): String = try {
        if (file.exists()) file.readText(Charsets.UTF_8) else ""
    } catch (_: IOException) {
        ""
    }

    fun clear() {
        try {
            file.delete()
        } catch (_: SecurityException) {
            // nothing to do
        }
    }

    private fun append(line: String): Boolean = try {
        // a test left running for days must not fill the disk: the journal simply stops growing
        if (file.length() >= maxBytes) {
            false
        } else {
            file.parentFile?.mkdirs()
            FileOutputStream(file, true).use { it.write("$line;.\n".toByteArray(Charsets.UTF_8)) }
            true
        }
    } catch (_: IOException) {
        false
    }
}
