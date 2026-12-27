package uz.rizqim.courier.track

import org.json.JSONException
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

/** The body and the answer of `POST /courier/locations` (docs/PHASE7_PLAN.md 7.2; the shape is frozen in K3-S0). */
object IngestCodec {
    /** `{points: [{t, lat, lng, acc, spd?, hdg?, bat?, mock?}], sent_at}`; times are ISO 8601 UTC. */
    fun encode(points: List<TrackPoint>, sentAt: Long): String {
        val out = StringBuilder(64 + points.size * 96)
        out.append("{\"points\":[")
        points.forEachIndexed { i, p ->
            if (i > 0) out.append(',')
            out.append("{\"t\":\"").append(iso(p.t)).append('"')
            out.append(",\"lat\":").append(String.format(Locale.US, "%.6f", p.lat))
            out.append(",\"lng\":").append(String.format(Locale.US, "%.6f", p.lng))
            out.append(",\"acc\":").append(String.format(Locale.US, "%.1f", p.acc))
            p.spd?.let { out.append(",\"spd\":").append(String.format(Locale.US, "%.1f", it)) }
            p.hdg?.let { out.append(",\"hdg\":").append(String.format(Locale.US, "%.0f", it)) }
            p.bat?.let { out.append(",\"bat\":").append(it) }
            if (p.mock) out.append(",\"mock\":true")
            out.append('}')
        }
        out.append("],\"sent_at\":\"").append(iso(sentAt)).append("\"}")
        return out.toString()
    }

    fun iso(epochMs: Long): String {
        val format = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSS'Z'", Locale.US)
        format.timeZone = TimeZone.getTimeZone("UTC")
        return format.format(Date(epochMs))
    }

    /** The `data` of a 2xx answer; `null` when the body is not what the contract says (the batch is then kept). */
    fun parseReply(body: String?): IngestReply? {
        if (body.isNullOrEmpty()) return null
        return try {
            val root = JSONObject(body)
            val data = root.optJSONObject("data") ?: root
            if (!data.has("shift") && !data.has("accepted")) return null
            IngestReply(
                accepted = data.optInt("accepted", 0),
                uploadS = data.optInt("upload_s", 0).takeIf { it > 0 },
                sampleS = data.optInt("sample_s", 0).takeIf { it > 0 },
                rev = if (data.has("rev") && !data.isNull("rev")) data.get("rev").toString() else null,
                shiftOpen = data.optString("shift", "open") != "ended",
            )
        } catch (_: JSONException) {
            null
        }
    }
}

data class IngestReply(
    val accepted: Int,
    val uploadS: Int?,
    val sampleS: Int?,
    val rev: String?,
    val shiftOpen: Boolean,
)
