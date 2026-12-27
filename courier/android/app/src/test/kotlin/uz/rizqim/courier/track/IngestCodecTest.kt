package uz.rizqim.courier.track

import com.sun.net.httpserver.HttpServer
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.net.InetSocketAddress

class IngestCodecTest {
    private var server: HttpServer? = null

    @After
    fun stop() {
        server?.stop(0)
    }

    @Test
    fun `the body is the contract's shape`() {
        val body = IngestCodec.encode(
            listOf(
                TrackPoint(t = 1_800_000_000_000L, lat = 41.311081, lng = 69.240562, acc = 12.34f, spd = 4.26f, hdg = 271.6f, bat = 64),
                TrackPoint(t = 1_800_000_010_000L, lat = 41.3112, lng = 69.2407, acc = 9f, mock = true),
            ),
            sentAt = 1_800_000_015_250L,
        )
        val json = JSONObject(body)
        assertEquals("2027-01-15T08:00:15.250Z", json.getString("sent_at"))
        val points = json.getJSONArray("points")
        assertEquals(2, points.length())
        val first = points.getJSONObject(0)
        assertEquals("2027-01-15T08:00:00.000Z", first.getString("t"))
        assertEquals(41.311081, first.getDouble("lat"), 1e-9)
        assertEquals(69.240562, first.getDouble("lng"), 1e-9)
        assertEquals(12.3, first.getDouble("acc"), 1e-9)
        assertEquals(4.3, first.getDouble("spd"), 1e-9)
        assertEquals(272, first.getInt("hdg"))
        assertEquals(64, first.getInt("bat"))
        assertFalse(first.has("mock"))
        val second = points.getJSONObject(1)
        assertTrue(second.getBoolean("mock"))
        assertFalse(second.has("spd"))
        assertFalse(second.has("hdg"))
        assertFalse(second.has("bat"))
    }

    @Test
    fun `an empty batch is a heartbeat`() {
        val json = JSONObject(IngestCodec.encode(emptyList(), sentAt = 1_800_000_000_000L))
        assertEquals(0, json.getJSONArray("points").length())
    }

    @Test
    fun `50 points fit the 16 KB body limit`() {
        val points = (0 until 50).map {
            TrackPoint(t = 1_800_000_000_000L + it, lat = -41.311081, lng = -169.240562, acc = 99.9f, spd = 33.3f, hdg = 359f, bat = 100, mock = true)
        }
        assertTrue(IngestCodec.encode(points, 1_800_000_000_000L).toByteArray().size < 16 * 1024)
    }

    @Test
    fun `the answer - envelope, bare data and garbage`() {
        val reply = IngestCodec.parseReply(
            """{"success":true,"message":"OK","data":{"accepted":6,"upload_s":60,"sample_s":10,"rev":41,"shift":"open"}}""",
        )!!
        assertEquals(6, reply.accepted)
        assertEquals(60, reply.uploadS)
        assertEquals(10, reply.sampleS)
        assertEquals("41", reply.rev)
        assertTrue(reply.shiftOpen)

        val ended = IngestCodec.parseReply("""{"accepted":0,"shift":"ended"}""")!!
        assertFalse(ended.shiftOpen)
        assertNull(ended.uploadS)
        assertNull(ended.rev)

        assertNull(IngestCodec.parseReply(null))
        assertNull(IngestCodec.parseReply(""))
        assertNull(IngestCodec.parseReply("<html>502</html>"))
        assertNull(IngestCodec.parseReply("""{"status":"ok"}"""))
    }

    @Test
    fun `the sender posts with the ingest token and reads the answer`() {
        var seenAuth: String? = null
        var seenBody: String? = null
        var seenType: String? = null
        val http = HttpServer.create(InetSocketAddress("127.0.0.1", 0), 0).also { server = it }
        http.createContext("/api/v1/courier/locations") { exchange ->
            seenAuth = exchange.requestHeaders.getFirst("Authorization")
            seenType = exchange.requestHeaders.getFirst("Content-Type")
            seenBody = exchange.requestBody.readBytes().toString(Charsets.UTF_8)
            val answer = """{"data":{"accepted":0,"shift":"open"}}""".toByteArray()
            exchange.sendResponseHeaders(200, answer.size.toLong())
            exchange.responseBody.use { it.write(answer) }
        }
        http.createContext("/busy") { exchange ->
            val answer = """{"success":false,"data":{"reason":"geo_unavailable"}}""".toByteArray()
            exchange.sendResponseHeaders(503, answer.size.toLong())
            exchange.responseBody.use { it.write(answer) }
        }
        http.createContext("/health") { exchange ->
            exchange.sendResponseHeaders(200, -1)
            exchange.close()
        }
        http.start()
        val base = "http://127.0.0.1:${http.address.port}"
        val sender = HttpSender(connectTimeoutMs = 2000, readTimeoutMs = 2000)
        // built at run time: not a key
        val token = "ingest-" + "t".repeat(6)

        val posted = sender.postJson("$base/api/v1/courier/locations", token, """{"points":[]}""")
        assertEquals(200, posted.status)
        assertTrue(posted.ok)
        assertEquals("Bearer $token", seenAuth)
        assertEquals("application/json", seenType)
        assertEquals("""{"points":[]}""", seenBody)
        assertTrue(IngestCodec.parseReply(posted.body)!!.shiftOpen)

        val busy = sender.postJson("$base/busy", token, "{}")
        assertEquals(503, busy.status)
        assertFalse(busy.ok)
        assertTrue(busy.body!!.contains("geo_unavailable"))

        assertTrue(sender.get("$base/health").ok)
    }

    @Test
    fun `no network is status 0, never an exception`() {
        val sender = HttpSender(connectTimeoutMs = 500, readTimeoutMs = 500)
        // a closed local port, and something that is not a URL
        assertEquals(0, sender.get("http://127.0.0.1:1/health").status)
        assertEquals(0, sender.get("not a url").status)
        assertFalse(sender.postJson("http://127.0.0.1:1/x", null, "{}").ok)
    }
}
