package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder
import java.io.File

/** docs/PHASE7_PLAN.md 7.5: the phone's buffer (2 000 points, the oldest half is thinned when full) and its file. */
class PointBufferTest {
    @get:Rule
    val folder = TemporaryFolder()

    private fun point(i: Int) = TrackPoint(
        t = T0 + i * 10_000L,
        // six decimals, as the file keeps them
        lat = (41_300_000 + i) / 1_000_000.0,
        lng = 69.2,
        acc = 8f,
        spd = 1.4f,
        hdg = 90f,
        bat = 77,
    )

    @Test
    fun `a full buffer thins its oldest half and keeps the newest half whole`() {
        val buffer = PointBuffer(capacity = 2000)
        for (i in 0 until 2000) assertFalse(buffer.add(point(i)))
        assertEquals(2000, buffer.size)

        // the 2001st point: the oldest 1000 become 500
        assertTrue(buffer.add(point(2000)))
        assertEquals(1501, buffer.size)
        val all = buffer.snapshot()
        // the first point of the gap stays, then every second one
        assertEquals(point(0), all[0])
        assertEquals(point(2), all[1])
        assertEquals(point(998), all[499])
        // the newest half is untouched
        assertEquals(point(1000), all[500])
        assertEquals(point(1001), all[501])
        assertEquals(point(2000), all.last())
        // still in time order
        assertEquals(all.sortedBy { it.t }, all)
    }

    @Test
    fun `a buffer never grows past its capacity, however long the gap`() {
        val buffer = PointBuffer(capacity = 2000)
        for (i in 0 until 20_000) buffer.add(point(i))
        assertTrue(buffer.size <= 2000)
        val all = buffer.snapshot()
        // the beginning of the way is still there, and the end is whole
        assertEquals(point(0), all.first())
        assertEquals(point(19_999), all.last())
        assertEquals(point(19_998), all[all.size - 2])
    }

    @Test
    fun `a batch is at most 50 of the oldest points and is removed only when the server took it`() {
        val buffer = PointBuffer()
        for (i in 0 until 120) buffer.add(point(i))
        val batch = buffer.batch(50)
        assertEquals(50, batch.size)
        assertEquals(point(0), batch.first())
        assertEquals(point(49), batch.last())
        // a refused upload (429, 503, no network) keeps everything
        assertEquals(120, buffer.size)
        assertEquals(batch, buffer.batch(50))

        // points taken while the request was in the air stay
        buffer.add(point(120))
        assertEquals(50, buffer.dropThrough(batch.last().t))
        assertEquals(71, buffer.size)
        assertEquals(point(50), buffer.batch(50).first())
    }

    @Test
    fun `an empty buffer gives an empty batch`() {
        val buffer = PointBuffer()
        assertTrue(buffer.batch(50).isEmpty())
        assertNull(buffer.last)
        assertEquals(0, buffer.dropThrough(Long.MAX_VALUE))
    }

    @Test
    fun `points older than the server would take are expired`() {
        val buffer = PointBuffer()
        for (i in 0 until 100) buffer.add(point(i))
        val now = point(99).t
        // 300 s at a point every 10 s: the last 31 stay
        assertEquals(69, buffer.expire(now, maxAgeS = 300))
        assertEquals(point(69), buffer.batch(50).first())
    }

    @Test
    fun `the file gives back what was appended, after a restart too`() {
        val file = File(folder.root, "track/buffer.txt")
        val store = BufferFile(file)
        assertTrue(store.load().isEmpty())
        for (i in 0 until 5) assertTrue(store.append(point(i)))

        val again = BufferFile(file).load()
        assertEquals((0 until 5).map(::point), again)
        assertEquals(5, PointBuffer(initial = again).size)
    }

    @Test
    fun `a line cut by a power loss and a line of garbage are dropped, the rest is read`() {
        val file = File(folder.root, "buffer.txt")
        val whole = point(1).toLine()
        val cut = point(2).toLine().dropLast(7)
        file.writeText(
            listOf(whole, "not a point", "", "1;2;3", point(3).toLine(), cut).joinToString("\n"),
        )
        assertEquals(listOf(point(1), point(3)), BufferFile(file).load())
    }

    @Test
    fun `a cut line is never read as a shorter number`() {
        val line = point(4).toLine()
        for (keep in 0 until line.length) {
            assertNull("cut at $keep", TrackPoint.parseLine(line.substring(0, keep)))
        }
        assertEquals(point(4), TrackPoint.parseLine(line))
    }

    @Test
    fun `rewrite replaces the file and leaves no temporary file`() {
        val file = File(folder.root, "buffer.txt")
        val store = BufferFile(file)
        for (i in 0 until 10) store.append(point(i))
        assertTrue(store.rewrite(listOf(point(8), point(9))))
        assertEquals(listOf(point(8), point(9)), store.load())
        assertFalse(File(file.path + ".tmp").exists())
        store.clear()
        assertFalse(file.exists())
        assertTrue(store.load().isEmpty())
    }

    @Test
    fun `an unwritable place does not throw`() {
        val store = BufferFile(File("/proc/nope/buffer.txt"))
        assertFalse(store.append(point(1)))
        assertFalse(store.rewrite(listOf(point(1))))
        assertTrue(store.load().isEmpty())
        store.clear()
    }

    @Test
    fun `optional fields survive the file`() {
        val bare = TrackPoint(t = T0, lat = -33.9, lng = -70.6, acc = 3.5f, mock = true)
        assertEquals(bare, TrackPoint.parseLine(bare.toLine()))
    }

    private companion object {
        const val T0 = 1_800_000_000_000L
    }
}
