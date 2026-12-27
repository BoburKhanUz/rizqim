package uz.rizqim.courier.track

import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.ByteArrayOutputStream
import java.io.InputStream
import java.net.InetAddress
import java.net.ServerSocket
import java.net.Socket
import java.net.SocketException

class IngestCodecTest {
    private var server: LocalServer? = null

    @After
    fun stop() {
        server?.close()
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
        val http = LocalServer { request ->
            when (request.path) {
                "/api/v1/courier/locations" -> {
                    seenAuth = request.headers["authorization"]
                    seenType = request.headers["content-type"]
                    seenBody = request.body
                    Answer(200, """{"data":{"accepted":0,"shift":"open"}}""")
                }
                "/busy" -> Answer(503, """{"success":false,"data":{"reason":"geo_unavailable"}}""")
                "/health" -> Answer(200, "")
                else -> Answer(404, "")
            }
        }.also { server = it }
        val base = "http://127.0.0.1:${http.port}"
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

private class Request(val path: String, val headers: Map<String, String>, val body: String)

private class Answer(val status: Int, val body: String)

/**
 * A one-request-per-connection HTTP/1.1 server on a local port, for [HttpSender]. Plain `java.net` on purpose: an
 * Android unit test compiles against android.jar, which does not have the HTTP server built into the JDK.
 */
private class LocalServer(private val handler: (Request) -> Answer) {
    private val socket = ServerSocket(0, 16, InetAddress.getByName("127.0.0.1"))
    val port: Int get() = socket.localPort

    private val thread = Thread {
        while (!socket.isClosed) {
            try {
                socket.accept().use { serve(it) }
            } catch (_: SocketException) {
                // closed by the test, or the client went away
            }
        }
    }.apply {
        isDaemon = true
        start()
    }

    fun close() {
        socket.close()
        thread.join(2000)
    }

    private fun serve(client: Socket) {
        val input = client.getInputStream()
        val requestLine = readLine(input) ?: return
        val headers = HashMap<String, String>()
        while (true) {
            val line = readLine(input)
            if (line.isNullOrEmpty()) break
            val at = line.indexOf(':')
            if (at > 0) headers[line.substring(0, at).trim().lowercase()] = line.substring(at + 1).trim()
        }
        val length = headers["content-length"]?.toIntOrNull() ?: 0
        val body = ByteArray(length)
        var read = 0
        while (read < length) {
            val n = input.read(body, read, length - read)
            if (n < 0) break
            read += n
        }
        val answer = handler(Request(requestLine.split(' ').getOrElse(1) { "" }, headers, String(body, 0, read, Charsets.UTF_8)))
        val bytes = answer.body.toByteArray(Charsets.UTF_8)
        val head = "HTTP/1.1 ${answer.status} X\r\nContent-Type: application/json\r\n" +
            "Content-Length: ${bytes.size}\r\nConnection: close\r\n\r\n"
        client.getOutputStream().apply {
            write(head.toByteArray(Charsets.US_ASCII))
            write(bytes)
            flush()
        }
    }

    /** One header line without its CRLF; `null` at the end of the stream. */
    private fun readLine(input: InputStream): String? {
        val line = ByteArrayOutputStream()
        while (true) {
            val b = input.read()
            if (b < 0) return if (line.size() == 0) null else line.toString("US-ASCII")
            if (b == '\n'.code) return line.toString("US-ASCII").trimEnd('\r')
            line.write(b)
        }
    }
}
