package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** docs/PHASE7_PLAN.md 7.5: the sampling ("siyraklash") and upload rules. */
class TrackRulesTest {
    private val active = TrackSettings().active
    private val idle = TrackSettings().idle

    /** A point [metres] north of the start, [seconds] after it. */
    private fun at(seconds: Long, metres: Double, acc: Float = 10f) = TrackPoint(
        t = T0 + seconds * 1000,
        lat = LAT + metres / 111_320.0,
        lng = LNG,
        acc = acc,
    )

    @Test
    fun `the first accurate fix is kept`() {
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(null, at(0, 0.0), active))
    }

    @Test
    fun `active - 10 seconds and 25 metres`() {
        val last = at(0, 0.0)
        assertEquals(Verdict.DROP_TOO_SOON, TrackRules.judge(last, at(9, 100.0), active))
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(10, 24.0), active))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, at(10, 26.0), active))
    }

    @Test
    fun `idle - 60 seconds and 150 metres`() {
        val last = at(0, 0.0)
        assertEquals(Verdict.DROP_TOO_SOON, TrackRules.judge(last, at(59, 500.0), idle))
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(60, 149.0), idle))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, at(60, 151.0), idle))
    }

    @Test
    fun `accuracy worse than 100 metres is dropped, exactly 100 is kept`() {
        assertEquals(Verdict.DROP_INACCURATE, TrackRules.judge(null, at(0, 0.0, acc = 100.5f), active))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(null, at(0, 0.0, acc = 100f), active))
        // an inaccurate fix does not become a heartbeat point either
        assertEquals(Verdict.DROP_INACCURATE, TrackRules.judge(at(0, 0.0), at(600, 0.0, acc = 400f), active))
    }

    @Test
    fun `impossible fixes are dropped`() {
        val zero = TrackPoint(t = T0, lat = 0.0, lng = 0.0, acc = 5f)
        val off = TrackPoint(t = T0, lat = 91.0, lng = LNG, acc = 5f)
        val nan = TrackPoint(t = T0, lat = Double.NaN, lng = LNG, acc = 5f)
        for (p in listOf(zero, off, nan)) assertEquals(Verdict.DROP_INVALID, TrackRules.judge(null, p, active))
    }

    @Test
    fun `a fix not newer than the last kept one is dropped`() {
        val last = at(100, 0.0)
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(100, 500.0), active))
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(40, 500.0), active))
    }

    @Test
    fun `standing still - one point every five minutes`() {
        val last = at(0, 0.0)
        var kept = 0
        var anchor = last
        // 30 minutes of fixes every 10 s that wander a few metres
        for (s in 10L..1800L step 10) {
            val next = at(s, (s % 3).toDouble())
            val verdict = TrackRules.judge(anchor, next, active)
            if (verdict.keeps) {
                assertEquals(Verdict.KEEP_HEARTBEAT, verdict)
                kept++
                anchor = next
            }
        }
        assertEquals(6, kept)
    }

    @Test
    fun `walking for a minute keeps a point every 10 seconds, not every fix`() {
        var anchor = at(0, 0.0)
        var kept = 0
        // a fix a second at 1,4 m/s: 25 m takes 18 s
        for (s in 1L..180L) {
            val next = at(s, s * 1.4)
            if (TrackRules.judge(anchor, next, active).keeps) {
                kept++
                anchor = next
            }
        }
        assertEquals(10, kept)
    }

    @Test
    fun `regimes`() {
        val s = TrackSettings()
        assertEquals(Regime.ACTIVE, TrackRules.regime(activeDelivery = true, trackIdle = false, stillS = 0, batteryPct = 80, settings = s))
        assertEquals(Regime.IDLE, TrackRules.regime(activeDelivery = false, trackIdle = true, stillS = 0, batteryPct = 80, settings = s))
        // track_idle off (Q4): no points at all without a delivery
        assertEquals(Regime.SILENT, TrackRules.regime(activeDelivery = false, trackIdle = false, stillS = 0, batteryPct = 80, settings = s))
        assertEquals(Regime.SILENT, TrackRules.regime(activeDelivery = false, trackIdle = false, stillS = 999, batteryPct = 5, settings = s))
        // still for more than 3 minutes, with or without a delivery
        assertEquals(Regime.ACTIVE, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 180, batteryPct = 80, settings = s))
        assertEquals(Regime.PAUSED, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 181, batteryPct = 80, settings = s))
        assertEquals(Regime.PAUSED, TrackRules.regime(activeDelivery = false, trackIdle = true, stillS = 181, batteryPct = 80, settings = s))
        // battery below 10 percent pauses only a courier without a delivery
        assertEquals(Regime.PAUSED, TrackRules.regime(activeDelivery = false, trackIdle = true, stillS = 0, batteryPct = 9, settings = s))
        assertEquals(Regime.IDLE, TrackRules.regime(activeDelivery = false, trackIdle = true, stillS = 0, batteryPct = 10, settings = s))
        assertEquals(Regime.ACTIVE, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 0, batteryPct = 3, settings = s))
        assertEquals(Regime.IDLE, TrackRules.regime(activeDelivery = false, trackIdle = true, stillS = 0, batteryPct = null, settings = s))
    }

    @Test
    fun `a paused courier wakes up by the distance of where they came from`() {
        assertEquals(active, TrackRules.sampling(Regime.PAUSED, activeDelivery = true))
        assertEquals(idle, TrackRules.sampling(Regime.PAUSED, activeDelivery = false))
        assertEquals(active, TrackRules.sampling(Regime.ACTIVE, activeDelivery = true))
        assertEquals(idle, TrackRules.sampling(Regime.IDLE, activeDelivery = false))
    }

    @Test
    fun `active uploads every 30 seconds or at 6 points`() {
        assertFalse(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 29, buffered = 5))
        assertTrue(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 30, buffered = 0))
        assertTrue(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 12, buffered = 6))
        // never faster than once in 10 seconds, however many points wait
        assertFalse(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 9, buffered = 50))
    }

    @Test
    fun `idle uploads every 120 seconds, silent and paused every 5 minutes`() {
        assertFalse(TrackRules.uploadDue(Regime.IDLE, sinceLastS = 119, buffered = 40))
        assertTrue(TrackRules.uploadDue(Regime.IDLE, sinceLastS = 120, buffered = 0))
        assertFalse(TrackRules.uploadDue(Regime.SILENT, sinceLastS = 299, buffered = 0))
        // an empty batch is the heartbeat
        assertTrue(TrackRules.uploadDue(Regime.SILENT, sinceLastS = 300, buffered = 0))
        assertFalse(TrackRules.uploadDue(Regime.PAUSED, sinceLastS = 299, buffered = 0))
        assertTrue(TrackRules.uploadDue(Regime.PAUSED, sinceLastS = 300, buffered = 0))
        // the heartbeat point goes with its upload, not five minutes later
        assertTrue(TrackRules.uploadDue(Regime.PAUSED, sinceLastS = 30, buffered = 1))
    }

    @Test
    fun `server pressure slows the uploads down and never speeds them up`() {
        assertEquals(30, TrackRules.uploadEveryS(Regime.ACTIVE, serverUploadS = null))
        assertEquals(60, TrackRules.uploadEveryS(Regime.ACTIVE, serverUploadS = 60))
        assertEquals(300, TrackRules.uploadEveryS(Regime.ACTIVE, serverUploadS = 300))
        assertEquals(30, TrackRules.uploadEveryS(Regime.ACTIVE, serverUploadS = 5))
        assertEquals(120, TrackRules.uploadEveryS(Regime.IDLE, serverUploadS = 60))
        assertEquals(300, TrackRules.uploadEveryS(Regime.PAUSED, serverUploadS = 60))
        // at 60 s the six-point trigger must not bring the 30 s pace back
        assertFalse(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 30, buffered = 6, serverUploadS = 60))
        assertTrue(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 30, buffered = 12, serverUploadS = 60))
        assertTrue(TrackRules.uploadDue(Regime.ACTIVE, sinceLastS = 60, buffered = 0, serverUploadS = 60))
    }

    @Test
    fun `distance`() {
        assertEquals(100.0, distanceMeters(at(0, 0.0), at(0, 100.0)), 0.5)
        assertEquals(0.0, distanceMeters(at(0, 0.0), at(5, 0.0)), 0.001)
    }

    private companion object {
        const val T0 = 1_800_000_000_000L
        const val LAT = 41.3
        const val LNG = 69.2
    }

    // --- after the review of K0-A -------------------------------------------------------------------------------

    @Test
    fun `the field test's walking rows never leave the active regime`() {
        // standing at a traffic light for ten minutes must not thin the fixes the test counts
        assertEquals(Regime.ACTIVE, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 600, batteryPct = 50, keepActive = true))
        assertEquals(Regime.ACTIVE, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 600, batteryPct = 3, keepActive = true))
        // without the flag the plan's rule holds (the stationary rows measure exactly that)
        assertEquals(Regime.PAUSED, TrackRules.regime(activeDelivery = true, trackIdle = true, stillS = 600, batteryPct = 50))
    }

    @Test
    fun `a wall clock set back does not silence the tracker`() {
        val last = at(1000, 0.0)
        // the phone's clock went back ten minutes; 30 s of real time passed since the last kept point
        val next = at(400, 80.0)
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, next, active))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, next, active, elapsedSinceLastMs = 30_000))
        // two fixes of the same instant are still one point
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(1000, 80.0), active, elapsedSinceLastMs = 200))
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(999, 80.0), active, elapsedSinceLastMs = 9_000))
    }

    @Test
    fun `an upload that got no answer is tried once more soon, a refusal never`() {
        // no answer at all (the radio was still asleep when the alarm woke the phone)
        assertTrue(TrackRules.quickRetry(status = 0, alreadyRetried = false))
        assertFalse(TrackRules.quickRetry(status = 0, alreadyRetried = true))
        // the server answered: 429 and 503 keep the pace (docs/PHASE7_PLAN.md 7.5), success needs nothing
        for (status in listOf(200, 401, 422, 429, 500, 503)) {
            assertFalse("$status", TrackRules.quickRetry(status = status, alreadyRetried = false))
        }
        assertEquals(10, TrackSettings().quickRetryS)
    }

    @Test
    fun `a forgotten field test expires, a shift does not`() {
        val hour = 3_600_000L
        assertFalse(TrackRules.testExpired(startedAt = T0, now = T0 + 5 * hour))
        assertTrue(TrackRules.testExpired(startedAt = T0, now = T0 + 6 * hour + 1))
        // a start time that was never written (an older build) or lies in the future is treated as expired
        assertTrue(TrackRules.testExpired(startedAt = 0, now = T0))
        assertTrue(TrackRules.testExpired(startedAt = T0 + hour, now = T0))
    }

    @Test
    fun `the field test only talks to an https address`() {
        assertTrue(TrackRules.testUrlAllowed("https://api.example.uz/api/v1/health"))
        assertTrue(TrackRules.testUrlAllowed("HTTPS://api.example.uz/x"))
        assertFalse(TrackRules.testUrlAllowed("http://localhost/api/v1/health"))
        assertFalse(TrackRules.testUrlAllowed("https://"))
        assertFalse(TrackRules.testUrlAllowed(""))
        assertFalse(TrackRules.testUrlAllowed("ftp://x"))
    }
}
