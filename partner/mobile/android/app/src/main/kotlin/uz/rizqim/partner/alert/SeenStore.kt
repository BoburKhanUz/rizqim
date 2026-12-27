package uz.rizqim.partner.alert

import java.io.File
import java.io.FileOutputStream
import java.io.IOException
import java.nio.channels.FileChannel
import java.nio.file.StandardOpenOption

/**
 * What the phone remembers about alerts, in one small file (docs/PHASE8_PLAN.md 4.2): for each of the last
 * [capacity] alerts the highest `seq` that was let through and whether the alert was stopped (a `stop` push) or
 * muted on this phone ("Ovozni o'chirish"). Ids and counters only: nothing of an order or a customer.
 *
 * The rules, none of which reads a time:
 * * a `ring` rings only when its `seq` is greater than the last one seen for its alert ([check]); the `test` event,
 *   which the server numbers by its own time, is dropped only when its `seq` equals the last one (`exact`);
 * * after [stop] no `ring` of that alert rings again, whatever its `seq`; after [mute] neither, and the handler
 *   keeps the alert's quiet notification on screen;
 * * signed out ([signedOut]) nothing rings at all;
 * * the memory belongs to one server and one sign-in: an alert id means nothing on another server, so [enter] with
 *   another server's name and [clear] (sign-in, sign-out) start empty.
 *
 * [check] remembers nothing; [record] does, and is called once the notification could be posted, so a ring that
 * could not be shown does not use up its number.
 *
 * The file is rewritten whole (temporary file, fsync, rename, fsync of the directory), so a killed process leaves
 * either the old or the new content. Every line ends with `;.`: a line cut by a power loss is dropped on load, the
 * others are kept. A failing disk never stops an alert: the answer then comes from memory alone, and
 * [takeWriteFailure] lets the handler write it into the journal.
 */
class SeenStore(private val file: File, private val capacity: Int = 100) {
    enum class Admit { NEW, DUPLICATE, STOPPED, MUTED }

    private class Entry(var lastSeq: Long, var state: Int)

    /** Oldest first; an alert moves to the end whenever it changes. */
    private val entries = LinkedHashMap<String, Entry>()
    private var scope = ""
    private var signedOut = false
    private var loaded = false
    private var writeFailed = false

    /** Whether a `ring` of [alertId] with [seq] may ring. Nothing is remembered: see [record]. */
    @Synchronized
    fun check(alertId: String, seq: Long, exact: Boolean): Admit {
        load()
        val entry = entries[alertId] ?: return Admit.NEW
        if (entry.state == STOPPED) return Admit.STOPPED
        if (entry.state == MUTED) return Admit.MUTED
        if (if (exact) seq == entry.lastSeq else seq <= entry.lastSeq) return Admit.DUPLICATE
        return Admit.NEW
    }

    /** Remembers that [seq] of [alertId] was let through. */
    @Synchronized
    fun record(alertId: String, seq: Long) {
        load()
        touch(alertId, Entry(seq, entries[alertId]?.state ?: OPEN))
    }

    /** Remembers that the server stopped [alertId]; `true` when it was not stopped before. */
    @Synchronized
    fun stop(alertId: String): Boolean {
        load()
        val entry = entries[alertId]
        if (entry != null && entry.state == STOPPED) return false
        touch(alertId, Entry(entry?.lastSeq ?: 0, STOPPED))
        return true
    }

    /** Remembers that [alertId] was muted on this phone. A stopped alert stays stopped. */
    @Synchronized
    fun mute(alertId: String) {
        load()
        val entry = entries[alertId]
        if (entry != null && entry.state != OPEN) return
        touch(alertId, Entry(entry?.lastSeq ?: 0, MUTED))
    }

    @Synchronized
    fun isStopped(alertId: String): Boolean {
        load()
        return entries[alertId]?.state == STOPPED
    }

    @Synchronized
    fun size(): Int {
        load()
        return entries.size
    }

    /**
     * The app talks to [server] (called at every start): when that is another server than the file was written
     * for, everything is forgotten. `true` when it was.
     */
    @Synchronized
    fun enter(server: String): Boolean {
        load()
        val name = server.filter { it in 'a'..'z' || it in 'A'..'Z' || it in '0'..'9' || it in "._:-" }.take(100)
        if (name == scope) return false
        scope = name
        signedOut = false
        entries.clear()
        save()
        return true
    }

    /** Sign-in and sign-out: another person, another store. */
    @Synchronized
    fun clear() {
        load()
        entries.clear()
        save()
    }

    /**
     * The person signed out here ([value]), or somebody is signed in again. Kept over [clear]; a phone where nobody
     * ever said either rings.
     */
    @Synchronized
    fun signedOut(value: Boolean) {
        load()
        if (signedOut == value) return
        signedOut = value
        save()
    }

    @Synchronized
    fun isSignedOut(): Boolean {
        load()
        return signedOut
    }

    /** `true` once after a write that failed since the last call. */
    @Synchronized
    fun takeWriteFailure(): Boolean {
        val failed = writeFailed
        writeFailed = false
        return failed
    }

    private fun touch(alertId: String, entry: Entry) {
        entries.remove(alertId)
        entries[alertId] = entry
        trim()
        save()
    }

    private fun trim() {
        while (entries.size > capacity) {
            val oldest = entries.keys.iterator()
            oldest.next()
            oldest.remove()
        }
    }

    private fun load() {
        if (loaded) return
        loaded = true
        try {
            if (!file.exists() || file.length() > MAX_BYTES) return
            for (line in file.readLines(Charsets.UTF_8)) {
                val parts = line.split(';')
                // S;<server>;.
                if (parts.size == 3 && parts[0] == "S" && parts[2] == ".") {
                    scope = parts[1]
                    continue
                }
                // X;out;.
                if (parts.size == 3 && parts[0] == "X" && parts[1] == "out" && parts[2] == ".") {
                    signedOut = true
                    continue
                }
                // A;<alert id>;<last seq>;<0 open | 1 stopped | 2 muted>;.
                if (parts.size != 5 || parts[0] != "A" || parts[4] != ".") continue
                val seq = parts[2].toLongOrNull() ?: continue
                val state = parts[3].toIntOrNull() ?: continue
                if (parts[1].isEmpty() || seq < 0 || parts[3].length != 1 || state !in OPEN..MUTED) continue
                entries.remove(parts[1])
                entries[parts[1]] = Entry(seq, state)
            }
            trim()
        } catch (_: IOException) {
            // unreadable: start empty; the next change rewrites the file
        } catch (_: SecurityException) {
            // the same
        }
    }

    private fun save() {
        try {
            file.parentFile?.mkdirs()
            val tmp = File(file.path + ".tmp")
            FileOutputStream(tmp).use { out ->
                val text = StringBuilder()
                if (scope.isNotEmpty()) text.append("S;").append(scope).append(";.\n")
                if (signedOut) text.append("X;out;.\n")
                for ((id, entry) in entries) {
                    text.append("A;").append(id).append(';').append(entry.lastSeq).append(';')
                        .append(entry.state).append(";.\n")
                }
                out.write(text.toString().toByteArray(Charsets.UTF_8))
                out.fd.sync()
            }
            if (!tmp.renameTo(file)) {
                file.delete()
                if (!tmp.renameTo(file)) throw IOException("rename")
            }
            syncDirectory(file.parentFile)
        } catch (_: IOException) {
            // memory still answers for this process
            writeFailed = true
        } catch (_: SecurityException) {
            writeFailed = true
        }
    }

    companion object {
        private const val OPEN = 0
        private const val STOPPED = 1
        private const val MUTED = 2

        /** A hundred lines are under 6 KB; a file far larger is not ours. */
        private const val MAX_BYTES = 256L * 1024

        /**
         * Makes the rename itself durable: a directory opened for reading can be forced on Linux, which is what
         * Android is (java.nio.channels.FileChannel.force). Where the system does not allow it the rename is still
         * atomic, only not yet on the disk; that is never an error.
         */
        fun syncDirectory(directory: File?) {
            if (directory == null) return
            try {
                FileChannel.open(directory.toPath(), StandardOpenOption.READ).use { it.force(true) }
            } catch (_: IOException) {
                // not supported here
            } catch (_: RuntimeException) {
                // the same (UnsupportedOperationException, SecurityException)
            }
        }
    }
}
