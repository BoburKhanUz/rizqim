package uz.rizqim.courier.track

import java.io.File
import java.io.FileOutputStream
import java.io.IOException

/**
 * The buffer on disk: one point a line, appended as it is taken, rewritten (to a temporary file, then renamed) when
 * points leave the buffer. A swiped-away or killed app loses nothing that was taken; a line cut by a power loss is
 * dropped on load ([TrackPoint.parseLine]).
 *
 * Every method swallows I/O errors and says so by its result: a full disk must not stop the tracking.
 */
class BufferFile(private val file: File) {
    /** Lines to rewrite the file after: an append-only file would grow for ever when uploads keep succeeding. */
    private var appendedSinceRewrite = 0

    fun load(): List<TrackPoint> = try {
        if (!file.exists()) emptyList() else file.readLines(Charsets.UTF_8).mapNotNull(TrackPoint::parseLine)
    } catch (_: IOException) {
        emptyList()
    }

    fun append(point: TrackPoint): Boolean = try {
        file.parentFile?.mkdirs()
        FileOutputStream(file, true).use { it.write((point.toLine() + "\n").toByteArray(Charsets.UTF_8)) }
        appendedSinceRewrite++
        true
    } catch (_: IOException) {
        false
    }

    fun rewrite(points: List<TrackPoint>): Boolean = try {
        file.parentFile?.mkdirs()
        val tmp = File(file.path + ".tmp")
        FileOutputStream(tmp).use { out ->
            val text = StringBuilder()
            for (p in points) text.append(p.toLine()).append('\n')
            out.write(text.toString().toByteArray(Charsets.UTF_8))
            out.fd.sync()
        }
        if (!tmp.renameTo(file)) {
            file.delete()
            if (!tmp.renameTo(file)) throw IOException("rename")
        }
        appendedSinceRewrite = 0
        true
    } catch (_: IOException) {
        false
    }

    fun clear() {
        try {
            file.delete()
            File(file.path + ".tmp").delete()
        } catch (_: SecurityException) {
            // nothing to do
        }
        appendedSinceRewrite = 0
    }
}
