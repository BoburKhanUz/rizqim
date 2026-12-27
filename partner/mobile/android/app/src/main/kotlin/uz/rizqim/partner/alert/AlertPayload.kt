package uz.rizqim.partner.alert

/**
 * The push payload of an order alert, exactly as docs/PHASE8_PLAN.md 6.3 freezes it (`data.type = order_alert`, FCM
 * data values are always strings). Parsing never throws and never keeps a field it does not know: a customer's name,
 * phone, address or a total that a future server put into the payload by mistake cannot reach a notification or a
 * file through here.
 *
 * No field is a time the phone acts on. `sent_at` is carried for the receipt journal only (4.2: "Xabardagi sent_at
 * faqat o'lchov uchun yoziladi").
 */
sealed class AlertMessage {
    /** What the notification shows; the server words it (order number, branch, type). Empty: the app's own text. */
    abstract val title: String
    abstract val body: String

    data class Ring(
        val alertId: String,
        val seq: Long,
        val kind: String,
        val orderUuid: String,
        /** The order's store: a linked account rings for another store than the one signed in to (plan 5.3). */
        val storeId: String,
        override val title: String,
        override val body: String,
        val sentAt: String,
    ) : AlertMessage()

    data class Stop(
        val alertId: String,
        val reason: String,
        override val title: String,
        override val body: String,
    ) : AlertMessage()

    data class Test(
        val seq: Long,
        override val title: String,
        override val body: String,
        val sentAt: String,
    ) : AlertMessage()
}

sealed class ParsedAlert {
    /** Not `type = order_alert`: another push of the app (`pos_alerts`, `order_updates`), none of this module's. */
    object NotOurs : ParsedAlert()

    /** An order alert the phone cannot act on; [event] is `bad` or `unknown` (an event this build does not know). */
    data class Rejected(val event: String) : ParsedAlert()

    data class Ok(val message: AlertMessage) : ParsedAlert()
}

object AlertPayload {
    const val TYPE = "order_alert"

    /** The key the journal and the notification tag use for the `test` event (it has no alert of its own). */
    const val TEST_ID = "test"

    /** FCM itself refuses more than 4096 bytes; twice that is not a message of our server. */
    const val MAX_TOTAL_CHARS = 8192
    const val MAX_FIELDS = 64
    const val MAX_TITLE = 120
    const val MAX_BODY = 240

    private val ID = Regex("^[A-Za-z0-9_-]{1,40}$")
    private val SEQ = Regex("^[0-9]{1,15}$")
    private val NUMBER = Regex("^[0-9]{1,18}$")
    private val UUID = Regex("^[0-9A-Fa-f-]{8,40}$")
    private val WORD = Regex("^[a-z_]{1,32}$")
    private val TIME = Regex("^[0-9TZ:.+-]{1,40}$")

    fun parse(data: Map<String, String?>?): ParsedAlert {
        if (data == null || data["type"] != TYPE) return ParsedAlert.NotOurs
        if (data.size > MAX_FIELDS) return ParsedAlert.Rejected("bad")
        var total = 0
        for ((key, value) in data) {
            total += key.length + (value?.length ?: 0)
            if (total > MAX_TOTAL_CHARS) return ParsedAlert.Rejected("bad")
        }
        val title = text(data["title"], MAX_TITLE)
        val body = text(data["body"], MAX_BODY)
        return when (data["event"]) {
            "ring" -> {
                val id = match(data["alert_id"], ID)
                val seq = seq(data["seq"])
                if (id == null || id == TEST_ID || seq == null) {
                    ParsedAlert.Rejected("bad")
                } else {
                    ParsedAlert.Ok(
                        AlertMessage.Ring(
                            alertId = id,
                            seq = seq,
                            kind = match(data["kind"], WORD) ?: "",
                            orderUuid = match(data["order_uuid"], UUID) ?: "",
                            storeId = match(data["store_id"], NUMBER) ?: "",
                            title = title,
                            body = body,
                            sentAt = match(data["sent_at"], TIME) ?: "",
                        ),
                    )
                }
            }
            "stop" -> {
                val id = match(data["alert_id"], ID)
                if (id == null || id == TEST_ID) {
                    ParsedAlert.Rejected("bad")
                } else {
                    ParsedAlert.Ok(AlertMessage.Stop(id, match(data["reason"], WORD) ?: "", title, body))
                }
            }
            "test" -> {
                val seq = seq(data["seq"])
                if (seq == null) {
                    ParsedAlert.Rejected("bad")
                } else {
                    ParsedAlert.Ok(AlertMessage.Test(seq, title, body, match(data["sent_at"], TIME) ?: ""))
                }
            }
            null -> ParsedAlert.Rejected("bad")
            else -> ParsedAlert.Rejected("unknown")
        }
    }

    /** An open alert of the server's list, as the Dart side hands it over; `null`: not one. */
    fun listed(alertId: String?, orderUuid: String?, storeId: String?, title: String?, body: String?): AlertMessage.Ring? {
        val id = match(alertId, ID) ?: return null
        if (id == TEST_ID) return null
        return AlertMessage.Ring(
            alertId = id,
            seq = 0,
            kind = "",
            orderUuid = match(orderUuid, UUID) ?: "",
            storeId = match(storeId, NUMBER) ?: "",
            title = text(title, MAX_TITLE),
            body = text(body, MAX_BODY),
            sentAt = "",
        )
    }

    /** The action of the intent a tapped alert notification opens the app with. */
    const val ACTION_OPEN = "uz.rizqim.partner.alert.OPEN"

    /**
     * What the app may take from the intent that opened it: the alert a notification was about, or `null`. The
     * extras are read with the payload's own patterns, as if they had come from outside (a PendingIntent of ours is
     * immutable and the activity's action is our own, yet an id that reaches Dart and a route is checked where it
     * enters). [replayed]: the system handed the same intent again (the task came back from the recents, the
     * activity was recreated): the alert was opened once already.
     */
    fun opened(
        action: String?,
        alertId: String?,
        event: String?,
        orderUuid: String?,
        storeId: String?,
        replayed: Boolean,
    ): Map<String, String>? {
        if (action != ACTION_OPEN || replayed) return null
        if (event != "ring" && event != "stop" && event != "test") return null
        val id = match(alertId, ID) ?: return null
        if ((id == TEST_ID) != (event == "test")) return null
        val order = if (orderUuid.isNullOrEmpty()) "" else match(orderUuid, UUID) ?: return null
        val store = if (storeId.isNullOrEmpty()) "" else match(storeId, NUMBER) ?: return null
        return mapOf("alertId" to id, "event" to event, "orderUuid" to order, "storeId" to store)
    }

    private fun match(value: String?, pattern: Regex): String? =
        if (value != null && value.length <= 64 && pattern.matches(value)) value else null

    private fun seq(value: String?): Long? {
        val digits = match(value, SEQ) ?: return null
        val number = digits.toLongOrNull() ?: return null
        return if (number > 0) number else null
    }

    /** One line of visible text: control characters become spaces, the length is capped. */
    private fun text(value: String?, max: Int): String {
        if (value == null) return ""
        val cut = if (value.length > max * 2) value.substring(0, max * 2) else value
        val clean = StringBuilder(cut.length)
        for (c in cut) clean.append(if (c.isISOControl()) ' ' else c)
        val trimmed = clean.toString().trim()
        return if (trimmed.length > max) trimmed.substring(0, max) else trimmed
    }
}
