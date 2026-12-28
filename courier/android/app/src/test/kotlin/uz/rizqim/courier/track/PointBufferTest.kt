package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder
import java.io.File

/** docs/PHASE7_PLAN.md, "Eski nuqtalar va bufer": the phone's buffer (50 points, the oldest falls out) and its file. */
class PointBufferTest {
    @get:Rule
    val folder = TemporaryFolder()

    private fun point(i: Int) = TrackPoint(
        t = T0 + i * 10_000L,
        at = E0 + i * 10_000L,
        // six decimals, as the file keeps them
        lat = (41_300_000 + i) / 1_000_000.0,
        lng = 69.2,
        acc = 8f,
        spd = 1.4f,
        hdg = 90f,
        bat = 77,
    )

    @Test
    fun `a full buffer lets its oldest point go`() {
        val buffer = PointBuffer()
        for (i in 0 until 50) assertFalse(buffer.add(point(i)))
        assertEquals(50, buffer.size)
        // true: the file must be written anew
        assertTrue(buffer.add(point(50)))
        assertEquals(50, buffer.size)
        assertEquals((1..50).map(::point), buffer.snapshot())
    }

    @Test
    fun `a buffer never grows past its capacity, however long the gap`() {
        val buffer = PointBuffer()
        for (i in 0 until 5_000) buffer.add(point(i))
        assertEquals((4_950 until 5_000).map(::point), buffer.snapshot())
    }

    @Test
    fun `a batch is removed only when the server took it, and only the batch`() {
        val buffer = PointBuffer()
        for (i in 0 until 40) buffer.add(point(i))
        val batch = buffer.batch(30)
        assertEquals((0 until 30).map(::point), batch)
        // a refused upload (429, 503, no network) keeps everything
        assertEquals(40, buffer.size)
        assertEquals(batch, buffer.batch(30))

        // points taken while the request was in the air stay
        buffer.add(point(40))
        assertEquals(30, buffer.drop(batch))
        assertEquals((30..40).map(::point), buffer.snapshot())
        assertEquals(0, buffer.drop(emptyList()))
    }

    @Test
    fun `an empty buffer gives an empty batch`() {
        val buffer = PointBuffer()
        assertTrue(buffer.batch(50).isEmpty())
        assertNull(buffer.last)
    }

    @Test
    fun `points older than the server would take are expired`() {
        val buffer = PointBuffer()
        for (i in 0 until 50) buffer.add(point(i))
        val now = point(49).at
        // 300 s at a point every 10 s: the last 31 stay
        assertEquals(19, buffer.expire(now, maxAgeS = 300))
        assertEquals(point(19), buffer.batch(50).first())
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
    fun `points from before a restart of the phone are not dated by the new clock`() {
        // both clocks agree: the service was killed and came back
        val p = point(0)
        assertTrue(p.sameClocks(wallNow = p.t + 60_000, elapsedNow = p.at + 60_000))
        // the phone restarted: its running clock began at zero, 100 s ago
        assertFalse(p.sameClocks(wallNow = p.t + 160_000, elapsedNow = 100_000))
        // a restart long ago, the running clock is ahead again
        assertFalse(p.sameClocks(wallNow = p.t + 90_000_000, elapsedNow = p.at + 100_000))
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
        val bare = TrackPoint(t = T0, at = E0, lat = -33.9, lng = -70.6, acc = 3.5f, mock = true)
        assertEquals(bare, TrackPoint.parseLine(bare.toLine()))
    }

    private companion object {
        const val T0 = 1_800_000_000_000L
        const val E0 = 7_000_000L
    }
}
