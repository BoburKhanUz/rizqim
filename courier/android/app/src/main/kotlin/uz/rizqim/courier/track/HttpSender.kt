package uz.rizqim.courier.track

import java.io.ByteArrayOutputStream
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.util.zip.GZIPOutputStream

/** [status] 0: no answer (no network, a timeout, a broken connection). */
data class HttpResult(val status: Int, val body: String?, val millis: Long) {
    val ok: Boolean get() = status in 200..299
}

/**
 * The tracker's only way out: `HttpURLConnection`, no Dart and no plugin, so it works with the Flutter engine gone
 * (docs/PHASE7_PLAN.md 3.1). It knows the ingest token and nothing else of the session.
 */
class HttpSender(private val connectTimeoutMs: Int = 10_000, private val readTimeoutMs: Int = 15_000) {
    fun get(url: String): HttpResult = call(url, null, null)

    fun postJson(url: String, token: String?, json: String): HttpResult = call(url, token, json)

    private fun call(url: String, token: String?, json: String?): HttpResult {
        val started = System.nanoTime()
        var connection: HttpURLConnection? = null
        return try {
            connection = (URL(url).openConnection() as HttpURLConnection).apply {
                connectTimeout = connectTimeoutMs
                readTimeout = readTimeoutMs
                useCaches = false
                instanceFollowRedirects = false
                setRequestProperty("Accept", "application/json")
                if (token != null) setRequestProperty("Authorization", "Bearer $token")
                if (json != null) {
                    requestMethod = "POST"
                    doOutput = true
                    setRequestProperty("Content-Type", "application/json")
                    val plain = json.toByteArray(Charsets.UTF_8)
                    // a batch of points shrinks several times; an empty one would only grow
                    val bytes = if (plain.size >= GZIP_FROM) gzip(plain) else plain
                    if (bytes !== plain) setRequestProperty("Content-Encoding", "gzip")
                    setFixedLengthStreamingMode(bytes.size)
                    outputStream.use { it.write(bytes) }
                }
            }
            val status = connection.responseCode
            val stream = if (status in 200..299) connection.inputStream else connection.errorStream
            // the answers are tiny; a larger body is cut, not buffered
            val body = stream?.use { input ->
                val buffer = ByteArray(MAX_BODY)
                var read = 0
                while (read < MAX_BODY) {
                    val n = input.read(buffer, read, MAX_BODY - read)
                    if (n < 0) break
                    read += n
                }
                String(buffer, 0, read, Charsets.UTF_8)
            }
            HttpResult(status, body, elapsed(started))
        } catch (_: IOException) {
            HttpResult(0, null, elapsed(started))
        } catch (_: RuntimeException) {
            // a malformed URL, a security refusal: the same "no answer" to the caller
            HttpResult(0, null, elapsed(started))
        } finally {
            connection?.disconnect()
        }
    }

    private fun gzip(plain: ByteArray): ByteArray {
        val out = ByteArrayOutputStream(plain.size / 2)
        GZIPOutputStream(out).use { it.write(plain) }
        return out.toByteArray()
    }

    private fun elapsed(startedNanos: Long): Long = (System.nanoTime() - startedNanos) / 1_000_000

    private companion object {
        const val MAX_BODY = 16 * 1024
        const val GZIP_FROM = 1024
    }
}
