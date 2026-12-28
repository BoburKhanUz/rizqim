package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * The whole tracker on a table: time goes by, fixes come, the server answers. Everything the service decides is here
 * (docs/PHASE7_PLAN.md, "Telefon rejimlari").
 */
class TrackMachineTest {
    private val machine = TrackMachine()
    private val buffer = PointBuffer()
    private var now = 1_000_000L
    private val sent = ArrayList<String>()

    private fun start(order: Boolean = true, trackIdle: Boolean = false) {
        machine.configure(order, trackIdle, keepActive = false, settings = TrackSettings(), now = now)
        machine.refresh(now, battery = 80)
    }

    private fun fix(metres: Double, acc: Float = 10f): Verdict {
        val p = TrackPoint(t = 1_800_000_000_000L + now, at = now, lat = 41.3 + metres / 111_320.0, lng = 69.2, acc = acc)
        val verdict = machine.onFix(p, now)
        if (verdict.keeps) buffer.add(p)
        machine.refresh(now, battery = 80)
        return verdict
    }

    /** One upload if it is due; [status] is what the server says. Records `n points` or `still` or `empty`. */
    private fun upload(status: Int = 200, accepted: Int? = null): String? {
        if (!machine.uploadDue(now, buffer.size)) return null
        val batch = buffer.batch(50)
        val still = machine.still(now, batch)
        machine.onUploadStarted(now)
        val outcome = TrackRules.outcome(status, answered = status == 200, shiftOpen = true)
        machine.onUploaded(outcome, batch, still, accepted = accepted ?: batch.size, startedAt = now, uploadS = null)
        if (outcome == Outcome.TAKEN || outcome == Outcome.DROP) buffer.drop(batch)
        return (if (batch.isNotEmpty()) "${batch.size}" else if (still) "still" else "empty").also { sent.add(it) }
    }

    private fun pass(seconds: Int, stepS: Int = 10, each: () -> Unit = {}) {
        repeat(seconds / stepS) {
            now += stepS * 1000L
            each()
            machine.refresh(now, battery = 80)
            upload()
        }
    }

    @Test
    fun `an order - precise location at once, points on the way`() {
        start()
        assertEquals(Regime.ACTIVE, machine.regime)
        var metres = 0.0
        pass(120) {
            metres += 60
            fix(metres)
        }
        assertEquals(Regime.ACTIVE, machine.regime)
        assertEquals(listOf("3", "3", "3", "3"), sent)
    }

    @Test
    fun `standing at the door - GPS goes off after three minutes and the customer goes on seeing the courier`() {
        start()
        fix(0.0)
        pass(170) { fix(3.0) }
        assertEquals(Regime.ACTIVE, machine.regime)
        pass(20) { fix(3.0) }
        assertEquals(Regime.PAUSED, machine.regime)
        assertEquals(Accuracy.BALANCED, machine.sampling?.accuracy)
        sent.clear()
        pass(600, stepS = 60) { fix(20.0, acc = 60f) }
        // the last point is said to be true every minute, and no rough point takes its place
        assertEquals(List(10) { "still" }, sent)
    }

    @Test
    fun `the last point never dies between the active and the paused regime`() {
        // the server keeps a point for 180 s; the phone pauses only after 180 s: without `still` before that the
        // courier would vanish from the map at every longer red light
        start()
        fix(0.0)
        now += 30_000
        assertEquals("1", upload())
        var confirmed = now
        repeat(60) {
            now += 10_000
            fix(2.0)
            if (upload() != null) {
                assertTrue("gap ${(now - confirmed) / 1000}", now - confirmed <= 90_000)
                assertEquals("still", sent.last())
                confirmed = now
            }
        }
    }

    @Test
    fun `setting off again wakes the tracker with the first fix`() {
        start()
        fix(0.0)
        pass(240) { fix(1.0) }
        assertEquals(Regime.PAUSED, machine.regime)
        now += 60_000
        // within its own accuracy: still here
        fix(180.0, acc = 200f)
        assertEquals(Regime.PAUSED, machine.regime)
        now += 60_000
        // too rough to be sent, but the courier has left
        assertEquals(Verdict.DROP_INACCURATE, fix(400.0, acc = 200f))
        assertEquals(Regime.ACTIVE, machine.regime)
        assertEquals(Accuracy.HIGH, machine.sampling?.accuracy)
        now += 10_000
        assertEquals(Verdict.KEEP_MOVED, fix(450.0, acc = 9f))
    }

    @Test
    fun `no still without a point the server knows, nor when the place is not known now`() {
        start()
        now += 30_000
        assertEquals("empty", upload())
        fix(0.0)
        now += 30_000
        assertEquals("1", upload())
        // location switched off: nothing says that the courier has not moved
        now += 200_000
        machine.refresh(now, battery = 80)
        assertEquals("empty", upload())
    }

    @Test
    fun `the server forgot the point - a new one is sent from the same place`() {
        start()
        fix(0.0)
        now += 30_000
        upload()
        // four minutes without a network, standing
        repeat(24) {
            now += 10_000
            fix(2.0)
            upload(status = 0)
        }
        // one a minute at most, and none older than the server takes
        assertTrue("${buffer.size}", buffer.size in 1..2)
        now += 60_000
        fix(2.0)
        assertTrue(upload()!!.toInt() >= 1)
        now += 60_000
        fix(2.0)
        assertEquals("still", upload())
    }

    @Test
    fun `a point the server did not take is not still true`() {
        start()
        fix(0.0)
        now += 30_000
        assertEquals("1", upload(accepted = 0))
        now += 25_000
        fix(1.0)
        now += 5_000
        assertEquals("empty", upload())
    }

    @Test
    fun `a busy server or no network is asked again at the usual pace, not faster`() {
        start()
        fix(0.0)
        for (status in listOf(0, 429, 503, 500)) {
            now += 30_000
            assertEquals("1", upload(status = status))
            now += 10_000
            assertNull(upload(status = status))
            now += 10_000
            assertNull(upload(status = status))
            now -= 20_000
        }
        assertEquals(1, buffer.size)
    }

    @Test
    fun `the server's pace holds until its next answer`() {
        start()
        now += 30_000
        machine.onUploadStarted(now)
        machine.onUploaded(Outcome.TAKEN, emptyList(), still = false, accepted = 0, startedAt = now, uploadS = 120)
        now += 90_000
        assertFalse(machine.uploadDue(now, 0))
        // an answer without a number (a refusal) does not lift it
        machine.onUploaded(Outcome.KEEP, emptyList(), still = false, accepted = 0, startedAt = now, uploadS = null)
        assertFalse(machine.uploadDue(now, 0))
        now += 30_000
        assertTrue(machine.uploadDue(now, 0))
        assertEquals(120, machine.uploadEveryS)
    }

    @Test
    fun `no order and track_idle off - the location is not asked for, the signal goes every five minutes`() {
        start(order = false)
        assertEquals(Regime.SILENT, machine.regime)
        assertNull(machine.sampling)
        pass(900)
        assertEquals(listOf("empty", "empty", "empty"), sent)
    }

    @Test
    fun `an order arrives - precise location at once, however long the courier stood`() {
        start(order = false, trackIdle = true)
        fix(0.0)
        pass(600, stepS = 60) { fix(1.0) }
        assertEquals(Regime.IDLE_PAUSED, machine.regime)
        machine.configure(true, true, keepActive = false, settings = TrackSettings(), now = now)
        machine.refresh(now, battery = 80)
        assertEquals(Regime.ACTIVE, machine.regime)
        // the same order again (a new token): the three minutes are not started anew
        now += 100_000
        machine.configure(true, true, keepActive = false, settings = TrackSettings(), now = now)
        now += 80_000
        assertEquals(Regime.PAUSED, machine.refresh(now, battery = 80))
    }

    @Test
    fun `the last order is delivered - the location is off again`() {
        start()
        fix(0.0)
        machine.configure(false, false, keepActive = false, settings = TrackSettings(), now = now)
        assertEquals(Regime.SILENT, machine.refresh(now, battery = 80))
        assertNull(machine.sampling)
    }

    @Test
    fun `no order, track_idle on, standing - one point in five minutes`() {
        start(order = false, trackIdle = true)
        fix(0.0)
        pass(240, stepS = 60) { fix(1.0) }
        assertEquals(Regime.IDLE_PAUSED, machine.regime)
        assertEquals(300, machine.sampling?.sampleS)
        sent.clear()
        repeat(4) {
            now += 300_000
            assertEquals(Verdict.KEEP_AGAIN, fix(1.0))
            assertEquals("1", upload())
        }
    }
}
