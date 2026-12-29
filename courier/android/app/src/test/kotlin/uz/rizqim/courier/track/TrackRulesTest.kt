package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** The regimes, the sampling and the upload pace of docs/PHASE7_PLAN.md, "K3-S0 da aniqlangan". */
class TrackRulesTest {
    private val s = TrackSettings()

    /** A point [metres] north of the start, [seconds] after it. */
    private fun at(seconds: Long, metres: Double, acc: Float = 10f) = TrackPoint(
        t = T0 + seconds * 1000,
        at = E0 + seconds * 1000,
        lat = LAT + metres / 111_320.0,
        lng = LNG,
        acc = acc,
    )

    private fun regime(
        order: Boolean,
        trackIdle: Boolean = false,
        stillS: Long = 0,
        battery: Int? = 80,
        keepActive: Boolean = false,
    ) = TrackRules.regime(order, trackIdle, stillS, battery, s, keepActive)

    // --- regimes ------------------------------------------------------------------------------------------------

    @Test
    fun `which regime`() {
        assertEquals(Regime.ACTIVE, regime(order = true))
        assertEquals(Regime.IDLE, regime(order = false, trackIdle = true))
        // track_idle off (the default): the phone is not asked for its location at all without an order
        assertEquals(Regime.SILENT, regime(order = false))
        assertEquals(Regime.SILENT, regime(order = false, stillS = 999, battery = 5))
    }

    @Test
    fun `standing for three minutes`() {
        assertEquals(Regime.ACTIVE, regime(order = true, stillS = 179))
        assertEquals(Regime.PAUSED, regime(order = true, stillS = 180))
        assertEquals(Regime.IDLE, regime(order = false, trackIdle = true, stillS = 179))
        assertEquals(Regime.IDLE_PAUSED, regime(order = false, trackIdle = true, stillS = 180))
    }

    @Test
    fun `a battery below 10 percent slows down only a courier without an order`() {
        assertEquals(Regime.IDLE_PAUSED, regime(order = false, trackIdle = true, battery = 9))
        assertEquals(Regime.IDLE, regime(order = false, trackIdle = true, battery = 10))
        assertEquals(Regime.IDLE, regime(order = false, trackIdle = true, battery = null))
        assertEquals(Regime.ACTIVE, regime(order = true, battery = 3))
    }

    @Test
    fun `the field test's walking rows never leave the active regime`() {
        assertEquals(Regime.ACTIVE, regime(order = true, stillS = 600, battery = 3, keepActive = true))
        assertEquals(Regime.PAUSED, regime(order = true, stillS = 600))
    }

    @Test
    fun `what each regime asks of the phone - the table of the plan`() {
        assertEquals(Sampling(Accuracy.HIGH, 10, 25), TrackRules.sampling(Regime.ACTIVE, s))
        // GPS is off while the courier stands: Wi-Fi and the antennas are enough to notice that they left
        assertEquals(Sampling(Accuracy.BALANCED, 60, null), TrackRules.sampling(Regime.PAUSED, s))
        assertEquals(Sampling(Accuracy.BALANCED, 60, 150), TrackRules.sampling(Regime.IDLE, s))
        assertEquals(Sampling(Accuracy.BALANCED, 300, null), TrackRules.sampling(Regime.IDLE_PAUSED, s))
        assertNull(TrackRules.sampling(Regime.SILENT, s))
    }

    // --- fixes --------------------------------------------------------------------------------------------------

    @Test
    fun `the first accurate fix is kept`() {
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(null, at(0, 0.0), Regime.ACTIVE, s))
    }

    @Test
    fun `active - 10 seconds and 25 metres`() {
        val last = at(0, 0.0)
        assertEquals(Verdict.DROP_TOO_SOON, TrackRules.judge(last, at(9, 100.0), Regime.ACTIVE, s))
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(10, 24.0), Regime.ACTIVE, s))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, at(10, 26.0), Regime.ACTIVE, s))
    }

    @Test
    fun `idle - 60 seconds and 150 metres`() {
        val last = at(0, 0.0)
        assertEquals(Verdict.DROP_TOO_SOON, TrackRules.judge(last, at(59, 500.0), Regime.IDLE, s))
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(60, 149.0), Regime.IDLE, s))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, at(60, 151.0), Regime.IDLE, s))
    }

    @Test
    fun `accuracy worse than 100 metres is never sent, exactly 100 is`() {
        assertEquals(Verdict.DROP_INACCURATE, TrackRules.judge(null, at(0, 0.0, acc = 100.5f), Regime.ACTIVE, s))
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(null, at(0, 0.0, acc = 100f), Regime.ACTIVE, s))
        assertEquals(
            Verdict.DROP_INACCURATE,
            TrackRules.judge(at(0, 0.0), at(600, 0.0, acc = 400f), Regime.PAUSED, s, lapsed = true),
        )
    }

    @Test
    fun `impossible fixes are dropped`() {
        val zero = TrackPoint(t = T0, at = E0, lat = 0.0, lng = 0.0, acc = 5f)
        val off = TrackPoint(t = T0, at = E0, lat = 91.0, lng = LNG, acc = 5f)
        val nan = TrackPoint(t = T0, at = E0, lat = Double.NaN, lng = LNG, acc = 5f)
        for (p in listOf(zero, off, nan)) assertEquals(Verdict.DROP_INVALID, TrackRules.judge(null, p, Regime.ACTIVE, s))
    }

    @Test
    fun `a fix not newer than the last kept one is dropped`() {
        val last = at(100, 0.0)
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(100, 500.0), Regime.ACTIVE, s))
        assertEquals(Verdict.DROP_OLD, TrackRules.judge(last, at(40, 500.0), Regime.ACTIVE, s))
    }

    @Test
    fun `the phone's clock set back or forward changes nothing`() {
        val last = at(1000, 0.0)
        // the wall clock went back ten minutes; the clock that never jumps says 30 s
        val back = at(1030, 80.0).copy(t = T0 + 400_000)
        assertEquals(Verdict.KEEP_MOVED, TrackRules.judge(last, back, Regime.ACTIVE, s))
        val forward = at(1002, 80.0).copy(t = T0 + 9_000_000)
        assertEquals(Verdict.DROP_TOO_SOON, TrackRules.judge(last, forward, Regime.ACTIVE, s))
    }

    @Test
    fun `standing still a new point is kept only when the server has forgotten the last one`() {
        val last = at(0, 0.0)
        // a rough fix 40 m aside would only make the dot jump on the customer's map
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(120, 40.0, acc = 60f), Regime.PAUSED, s))
        assertEquals(Verdict.KEEP_AGAIN, TrackRules.judge(last, at(120, 40.0, acc = 60f), Regime.PAUSED, s, lapsed = true))
        // and not with every fix: the buffer must not fill with one place while there is no network
        assertEquals(Verdict.DROP_TOO_CLOSE, TrackRules.judge(last, at(59, 0.0), Regime.ACTIVE, s, lapsed = true))
        assertEquals(Verdict.KEEP_AGAIN, TrackRules.judge(last, at(60, 0.0), Regime.ACTIVE, s, lapsed = true))
    }

    @Test
    fun `left the place - farther than 50 metres and than the fix's own accuracy`() {
        val stop = at(0, 0.0)
        assertFalse(TrackRules.left(stop, at(60, 49.0)))
        assertTrue(TrackRules.left(stop, at(60, 51.0)))
        assertFalse(TrackRules.left(stop, at(60, 180.0, acc = 200f)))
        // too rough to be sent, good enough to know that they left
        assertTrue(TrackRules.left(stop, at(60, 260.0, acc = 200f)))
        assertFalse(TrackRules.left(null, at(60, 260.0)))
    }

    // --- uploads ------------------------------------------------------------------------------------------------

    private fun due(regime: Regime, sinceS: Long, buffered: Int = 0, server: Int? = null) =
        TrackRules.uploadDue(regime, sinceS, buffered, server, s)

    @Test
    fun `active uploads every 30 seconds or at 6 points`() {
        assertFalse(due(Regime.ACTIVE, 29, buffered = 5))
        assertTrue(due(Regime.ACTIVE, 30))
        assertTrue(due(Regime.ACTIVE, 12, buffered = 6))
        // never faster than once in 10 seconds, however many points wait
        assertFalse(due(Regime.ACTIVE, 9, buffered = 50))
    }

    @Test
    fun `the other regimes keep their pace`() {
        assertFalse(due(Regime.PAUSED, 59))
        assertTrue(due(Regime.PAUSED, 60))
        assertFalse(due(Regime.IDLE, 119, buffered = 40))
        assertTrue(due(Regime.IDLE, 120))
        assertFalse(due(Regime.SILENT, 299))
        assertTrue(due(Regime.SILENT, 300))
        assertFalse(due(Regime.IDLE_PAUSED, 299))
        assertTrue(due(Regime.IDLE_PAUSED, 300))
        // the one point of five minutes goes when it is taken, not when it is five minutes old and refused
        assertTrue(due(Regime.IDLE_PAUSED, 150, buffered = 1))
        assertFalse(due(Regime.IDLE_PAUSED, 149, buffered = 1))
    }

    @Test
    fun `the answer's upload_s slows a phone down and never speeds it up`() {
        assertEquals(30, TrackRules.uploadEveryS(Regime.ACTIVE, null, s))
        assertEquals(60, TrackRules.uploadEveryS(Regime.ACTIVE, 60, s))
        assertEquals(300, TrackRules.uploadEveryS(Regime.ACTIVE, 300, s))
        assertEquals(30, TrackRules.uploadEveryS(Regime.ACTIVE, 5, s))
        assertEquals(60, TrackRules.uploadEveryS(Regime.PAUSED, 30, s))
        assertEquals(120, TrackRules.uploadEveryS(Regime.PAUSED, 120, s))
        assertEquals(120, TrackRules.uploadEveryS(Regime.IDLE, 30, s))
        assertEquals(300, TrackRules.uploadEveryS(Regime.IDLE_PAUSED, 60, s))
        assertEquals(300, TrackRules.uploadEveryS(Regime.SILENT, 30, s))
        // a silly number from outside does not silence the phone for a day
        assertEquals(900, TrackRules.uploadEveryS(Regime.ACTIVE, 86_400, s))
        // at 60 s the six-point trigger must not bring the 30 s pace back
        assertFalse(due(Regime.ACTIVE, 30, buffered = 6, server = 60))
        assertTrue(due(Regime.ACTIVE, 30, buffered = 12, server = 60))
        assertTrue(due(Regime.ACTIVE, 60, server = 60))
    }

    @Test
    fun `what each answer means`() {
        assertEquals(Outcome.TAKEN, TrackRules.outcome(200, answered = true, shiftOpen = true))
        assertEquals(Outcome.STOP, TrackRules.outcome(200, answered = true, shiftOpen = false))
        assertEquals(Outcome.STOP, TrackRules.outcome(401, answered = false, shiftOpen = true))
        // the server will never take this batch: the next one may be fine
        assertEquals(Outcome.DROP, TrackRules.outcome(413, answered = false, shiftOpen = true))
        assertEquals(Outcome.DROP, TrackRules.outcome(422, answered = false, shiftOpen = true))
        // busy (nginx or the app, with or without a reason), a server error, no network: the points wait
        for (status in listOf(429, 503, 500, 501, 502, 504, 404, 403, 0, -1)) {
            assertEquals("$status", Outcome.KEEP, TrackRules.outcome(status, answered = false, shiftOpen = true))
        }
        // a 200 that is not the contract's (someone else's page on a public Wi-Fi) took nothing
        assertEquals(Outcome.KEEP, TrackRules.outcome(200, answered = false, shiftOpen = true))
    }

    // --- the rest -----------------------------------------------------------------------------------------------

    @Test
    fun `distance`() {
        assertEquals(100.0, distanceMeters(at(0, 0.0), at(0, 100.0)), 0.5)
        assertEquals(0.0, distanceMeters(at(0, 0.0), at(5, 0.0)), 0.001)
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
    fun `a token kept longer than it can live is not used again`() {
        val hour = 3_600_000L
        assertFalse(TrackRules.tokenOutlived(savedAt = T0, now = T0 + 23 * hour))
        assertTrue(TrackRules.tokenOutlived(savedAt = T0, now = T0 + 24 * hour))
        // the phone's clock was set back: the server decides, not the phone
        assertFalse(TrackRules.tokenOutlived(savedAt = T0 + hour, now = T0))
    }

    @Test
    fun `the tracker only talks to an https address`() {
        assertTrue(TrackRules.urlAllowed("https://api.example.uz/api/v1/health"))
        assertTrue(TrackRules.urlAllowed("HTTPS://api.example.uz/x"))
        assertFalse(TrackRules.urlAllowed("http://localhost/api/v1/health"))
        assertFalse(TrackRules.urlAllowed("https://"))
        assertFalse(TrackRules.urlAllowed(""))
        assertFalse(TrackRules.urlAllowed("ftp://x"))
    }

    private companion object {
        const val T0 = 1_800_000_000_000L
        const val E0 = 50_000_000L
        const val LAT = 41.3
        const val LNG = 69.2
    }

    @Test
    fun `a service that died with the phone was not killed by its battery manager`() {
        val started = 1_798_000_000_000L
        val now = started + 3_600_000L
        // switched on long before the shift: something ended the service while the phone ran
        assertTrue(TrackRules.phoneStayedOn(started, now, elapsed = 9 * 3_600_000L))
        // switched on ten minutes ago: the battery was empty, or it was restarted
        assertFalse(TrackRules.phoneStayedOn(started, now, elapsed = 600_000L))
    }
}
