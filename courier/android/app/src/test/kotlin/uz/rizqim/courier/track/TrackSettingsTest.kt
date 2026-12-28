package uz.rizqim.courier.track

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** The numbers come from the server (`gps` of GET /courier/me); the phone keeps them for a restart without Dart. */
class TrackSettingsTest {
    @Test
    fun `the defaults are the contract's numbers`() {
        val gps = Fixtures.json("courier.me.tracking").getJSONObject("response").getJSONObject("data").getJSONObject("gps")
        assertEquals(TrackSettings(), TrackSettings.of(flat(gps)))
    }

    @Test
    fun `the server's numbers are used, within reason`() {
        val s = TrackSettings.of(
            mapOf(
                "activeSampleS" to 15, "activeDistanceM" to 40, "activeUploadS" to 45,
                "idleSampleS" to 90, "idleDistanceM" to 200, "idleUploadS" to 180,
                "pausedSampleS" to 90, "heartbeatS" to 600, "maxBatch" to 30, "maxAgeS" to 240,
            ),
        )
        assertEquals(TrackSettings(15, 40, 45, 90, 200, 180, 90, 600, 30, 240), s)

        val wild = TrackSettings.of(mapOf("activeSampleS" to 0, "activeUploadS" to -5, "heartbeatS" to 1_000_000, "maxBatch" to 5000, "maxAgeS" to 0))
        assertEquals(5, wild.activeSampleS)
        assertEquals(10, wild.activeUploadS)
        assertEquals(900, wild.heartbeatS)
        assertEquals(50, wild.maxBatch)
        assertEquals(60, wild.maxAgeS)
        // nothing said: the plan's numbers
        assertEquals(TrackSettings(), TrackSettings.of(emptyMap()))
    }

    @Test
    fun `one line of text and back`() {
        val s = TrackSettings(15, 40, 45, 90, 200, 180, 90, 600, 30, 240)
        assertEquals(s, TrackSettings.parseLine(s.toLine()))
        assertNull(TrackSettings.parseLine(null))
        assertNull(TrackSettings.parseLine(""))
        assertNull(TrackSettings.parseLine("1;2;3"))
        assertNull(TrackSettings.parseLine(s.toLine().replace("15", "x")))
    }

    private fun flat(gps: JSONObject): Map<String, Int> {
        val active = gps.getJSONObject("active")
        val idle = gps.getJSONObject("idle")
        val paused = gps.getJSONObject("paused")
        return mapOf(
            "activeSampleS" to active.getInt("sample_s"),
            "activeDistanceM" to active.getInt("min_distance_m"),
            "activeUploadS" to active.getInt("upload_s"),
            "idleSampleS" to idle.getInt("sample_s"),
            "idleDistanceM" to idle.getInt("min_distance_m"),
            "idleUploadS" to idle.getInt("upload_s"),
            "pausedSampleS" to paused.getInt("sample_s"),
            "heartbeatS" to paused.getInt("heartbeat_s"),
            "maxBatch" to gps.getInt("max_batch"),
            "maxAgeS" to gps.getInt("max_age_s"),
        )
    }
}
