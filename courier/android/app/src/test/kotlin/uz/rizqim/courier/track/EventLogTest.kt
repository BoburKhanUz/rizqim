package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder
import java.io.File

class EventLogTest {
    @get:Rule
    val folder = TemporaryFolder()

    @Test
    fun `events are whole lines in the order they happened`() {
        val log = EventLog(File(folder.root, "test/log.txt"))
        assertEquals("", log.read())
        log.start(1000, "start")
        log.point(2000, 12.7f, kept = true)
        log.point(3000, 250f, kept = false)
        log.request(4000, ok = true, status = 200, millis = 180)
        log.request(5000, ok = false, status = 0, millis = 10_000)
        log.memory(6000, 91_234)
        log.battery(7000, 83, charging = false, saver = true, screenOn = false)
        log.start(8000, "stop")
        assertEquals(
            listOf(
                "S;1000;start;.",
                "P;2000;12;1;.",
                "P;3000;250;0;.",
                "R;4000;1;200;180;.",
                "R;5000;0;0;10000;.",
                "M;6000;91234;.",
                "B;7000;83;0;1;0;.",
                "S;8000;stop;.",
            ),
            log.read().trim().lines(),
        )
        // the journal survives the process
        assertEquals(8, EventLog(File(folder.root, "test/log.txt")).read().trim().lines().size)
    }

    @Test
    fun `a change of the regime is a line - the wake-up is measured by it`() {
        val log = EventLog(File(folder.root, "log.txt"))
        log.regime(1000, Regime.PAUSED)
        log.regime(2000, Regime.ACTIVE)
        assertEquals("G;1000;paused;.\nG;2000;active;.\n", log.read())
    }

    @Test
    fun `a fix too coarse for a map is told apart from a point`() {
        val log = EventLog(File(folder.root, "log.txt"))
        log.coarse(1000, 740.6f)
        log.coarse(2000, Float.MAX_VALUE)
        assertEquals("C;1000;740;.\nC;2000;100000;.\n", log.read())
    }

    @Test
    fun `no coordinate is ever written`() {
        val log = EventLog(File(folder.root, "log.txt"))
        log.point(1000, 9f, kept = true)
        assertFalse(log.read().contains("."+"3"))
        assertFalse(log.read().contains("41"))
    }

    @Test
    fun `the journal stops growing at its limit and clears`() {
        val file = File(folder.root, "log.txt")
        val log = EventLog(file, maxBytes = 200)
        var written = 0
        for (i in 0 until 100) if (log.memory(i.toLong(), 1)) written++
        assertTrue(written in 1..99)
        assertTrue(file.length() < 260)
        log.clear()
        assertEquals("", log.read())
    }

    @Test
    fun `a run's start line names its scenario and attempt, and the screen state is in the battery line`() {
        val log = EventLog(File(folder.root, "log.txt"))
        log.start(1000, "start", "walk60", "2")
        log.start(2000, "task_removed")
        log.start(3000, "alive")
        log.battery(4000, 71, charging = false, saver = false, screenOn = true)
        log.battery(5000, 70, charging = true, saver = true, screenOn = false)
        assertEquals(
            listOf("S;1000;start;walk60;2;.", "S;2000;task_removed;.", "S;3000;alive;.", "B;4000;71;0;0;1;.", "B;5000;70;1;1;0;."),
            log.read().trim().lines(),
        )
    }

    @Test
    fun `a label cannot break the line format`() {
        val log = EventLog(File(folder.root, "log.txt"))
        log.start(1000, "start", "wa;lk\n60", "x.y")
        assertEquals("S;1000;start;walk60;xy;.", log.read().trim())
    }
}
