package uz.rizqim.partner.alert

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.ContentResolver
import android.content.Context
import android.content.Intent
import android.media.AudioAttributes
import android.media.AudioManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import uz.rizqim.partner.MainActivity
import uz.rizqim.partner.R

/**
 * The notifications of an order alert and their channels (docs/PHASE8_PLAN.md 4.2 "Q2", 4.3). Android only; the
 * rules that decide which of these is posted are [AlertHandler]'s.
 *
 * Channels. Sound, importance and vibration of a channel cannot be changed by the app once it exists
 * (NotificationChannel.setSound: "Only modifiable before the channel is submitted"), so every id carries a version:
 * * [CHANNEL_ALARM] `partner_order_alert_v1`: the alarm. High importance, the app's own ring with USAGE_ALARM (the
 *   alarm volume, which silent and vibrate mode do not mute), vibration.
 * * [CHANNEL_PLAIN] `partner_order_alert_plain_v1`: the same ring on the ordinary notification path
 *   (USAGE_NOTIFICATION). Exists for the field test's comparison (4.8).
 * * [CHANNEL_SERVICE] `partner_order_alert_service_v1`: high importance, no sound of its own: an alert's
 *   notification while the fallback service ([RingService]) plays the ring itself (V2). One notification an alert.
 * * [CHANNEL_INFO] `partner_order_info_v1`: low importance, never a sound: the notice after a `stop`, an alert
 *   shown while the phone must stay quiet (Do Not Disturb, the app rings by itself, muted on this phone), and the
 *   fallback service's own "tap to silence" notification. A separate silent channel is the one way to be silent
 *   that does not depend on how a vendor's system treats a flag.
 *
 * `rang` in the journal means audible ([AlertModels.audible]): what the user did to the channel in the system
 * settings (lowered it, took the sound away, blocked it) and the volume are read every time a ring is posted.
 */
class AlertNotifier(context: Context) : AlertEffects {
    private val app: Context = context.applicationContext
    private val manager = app.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager

    /** Creates the channels (or renames them after a language change). Safe to call every time. */
    fun ensureChannels() {
        // The resource is named, not numbered: a numeric resource id may change with an update, and the channel
        // keeps the Uri for as long as the app is installed (NotificationChannel.setSound)
        val sound = soundUri(app)
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_ALARM, app.getString(R.string.alert_channel_alarm), NotificationManager.IMPORTANCE_HIGH).apply {
                description = app.getString(R.string.alert_channel_alarm_description)
                setSound(sound, attributes(AudioAttributes.USAGE_ALARM))
                enableVibration(true)
                vibrationPattern = VIBRATION
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
                setShowBadge(true)
            },
        )
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_PLAIN, app.getString(R.string.alert_channel_plain), NotificationManager.IMPORTANCE_HIGH).apply {
                description = app.getString(R.string.alert_channel_plain_description)
                setSound(sound, attributes(AudioAttributes.USAGE_NOTIFICATION))
                enableVibration(true)
                vibrationPattern = VIBRATION
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
            },
        )
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_SERVICE, app.getString(R.string.alert_channel_service), NotificationManager.IMPORTANCE_HIGH).apply {
                description = app.getString(R.string.alert_channel_service_description)
                setSound(null, null)
                enableVibration(true)
                vibrationPattern = VIBRATION
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
            },
        )
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_INFO, app.getString(R.string.alert_channel_info), NotificationManager.IMPORTANCE_LOW).apply {
                description = app.getString(R.string.alert_channel_info_description)
                setSound(null, null)
                enableVibration(false)
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
            },
        )
    }

    override fun postAlarm(tag: String, message: AlertMessage, path: String): Posted {
        ensureChannels()
        val channel = if (path == AlertModes.PATH_PLAIN) CHANNEL_PLAIN else CHANNEL_ALARM
        val notification = ringing(channel, tag, message).build()
        // "the audio will be repeated until the notification is cancelled or the notification window is opened"
        notification.flags = notification.flags or Notification.FLAG_INSISTENT
        manager.notify(tag, NOTIFICATION_ID, notification)
        PhoneWatch.ringing(app)
        // Read after the post, from the system: what the user made of the channel, and the volume of its path
        return Posted(shown = visible(channel), audible = audible(channel, path))
    }

    override fun postCarried(tag: String, message: AlertMessage): Boolean {
        ensureChannels()
        val notification = ringing(CHANNEL_SERVICE, tag, message)
            // A swipe ends this alert's sound (the tap opens the app, which ends every sound)
            .setDeleteIntent(RingService.silenceIntent(app, tag))
            .build()
        manager.notify(tag, NOTIFICATION_ID, notification)
        return visible(CHANNEL_SERVICE)
    }

    override fun postQuiet(tag: String, message: AlertMessage): Boolean {
        ensureChannels()
        manager.notify(tag, NOTIFICATION_ID, ringing(CHANNEL_INFO, tag, message).build())
        return visible(CHANNEL_INFO)
    }

    override fun postInfo(tag: String, message: AlertMessage): Boolean {
        ensureChannels()
        val notification = base(CHANNEL_INFO, tag, message, R.string.alert_stop_title, R.string.alert_stop_body)
            .setCategory(Notification.CATEGORY_STATUS)
            .setTimeoutAfter(AlertLimits.STOP_NOTICE_MS)
            .build()
        manager.notify(tag, NOTIFICATION_ID, notification)
        return visible(CHANNEL_INFO)
    }

    override fun startRingService(tag: String, message: AlertMessage, path: String): Boolean {
        ensureChannels()
        return RingService.start(app, tag, message, path).also { if (it) PhoneWatch.ringing(app) }
    }

    override fun stopRingService(tag: String) = RingService.stop(app, tag, byPerson = false)

    override fun silenceAll() = RingService.stop(app, null, byPerson = true)

    /**
     * The notification of [tag] as it is on screen, posted again on the silent channel: the same words, the same
     * tap, no sound. It goes by itself when no alert can be open any more. Nothing on screen: nothing to do.
     */
    override fun quieten(tag: String) {
        ensureChannels()
        val current = manager.activeNotifications.firstOrNull { it.tag == tag && it.id == NOTIFICATION_ID } ?: return
        if (current.notification.channelId == CHANNEL_INFO) return
        val extras = current.notification.extras
        val text = extras.getCharSequence(Notification.EXTRA_TEXT)
        val builder = Notification.Builder(app, CHANNEL_INFO)
            .setSmallIcon(R.drawable.ic_stat_alert)
            .setContentTitle(extras.getCharSequence(Notification.EXTRA_TITLE))
            .setContentText(text)
            .setStyle(Notification.BigTextStyle().bigText(text))
            .setVisibility(Notification.VISIBILITY_PUBLIC)
            .setCategory(Notification.CATEGORY_STATUS)
            .setColor(COLOR)
            .setAutoCancel(true)
            .setShowWhen(true)
            .setWhen(current.notification.`when`)
            .setContentIntent(current.notification.contentIntent)
            .setTimeoutAfter(AlertLimits.QUIET_NOTICE_MS)
        manager.notify(tag, NOTIFICATION_ID, builder.build())
    }

    /**
     * The fallback service's own notification (a foreground service must have one): it says that the app is
     * ringing and that a tap ends the sound. The alerts themselves have their own notifications ([postCarried]).
     */
    fun serviceNotification(): Notification {
        ensureChannels()
        val silence = RingService.silenceIntent(app, null)
        val builder = Notification.Builder(app, CHANNEL_INFO)
            .setSmallIcon(R.drawable.ic_stat_alert)
            .setContentTitle(app.getString(R.string.alert_service_title))
            .setContentText(app.getString(R.string.alert_service_body))
            .setVisibility(Notification.VISIBILITY_PUBLIC)
            .setCategory(Notification.CATEGORY_ALARM)
            .setColor(COLOR)
            .setOngoing(true)
            .setContentIntent(silence)
            .setDeleteIntent(silence)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            builder.setForegroundServiceBehavior(Notification.FOREGROUND_SERVICE_IMMEDIATE)
        }
        return builder.build()
    }

    /** Takes the notification of [tag] away. */
    override fun cancel(tag: String) = manager.cancel(tag, NOTIFICATION_ID)

    /**
     * Whether a ring posted to [channel] now is heard: the channel as the user left it, and the volume of the audio
     * path it rings on. The alarm path follows the alarm volume alone; the plain path is silent in silent and
     * vibrate mode too.
     */
    fun audible(channel: String, path: String): Boolean {
        val found = manager.getNotificationChannel(channel)
        return AlertModels.audible(
            notificationsOn = manager.areNotificationsEnabled(),
            importance = found?.importance,
            hasSound = found?.sound != null,
            volume = pathVolume(app, path),
        )
    }

    /** Whether the system shows what is posted to [channel]: notifications are on and the channel is not blocked. */
    fun visible(channel: String): Boolean {
        if (!manager.areNotificationsEnabled()) return false
        val importance = manager.getNotificationChannel(channel)?.importance ?: return false
        return importance != NotificationManager.IMPORTANCE_NONE
    }

    /** What the field-test screen and (from H1) the "signal health" list show about a channel. */
    fun channelState(channel: String): Map<String, Any?> {
        val found = manager.getNotificationChannel(channel)
        return mapOf(
            "exists" to (found != null),
            "importance" to found?.importance,
            // still interrupts and still has a sound: what `channel_enabled` reports for a V1 channel
            "rings" to AlertModels.audible(manager.areNotificationsEnabled(), found?.importance, found?.sound != null, 1),
            // the user may have picked another sound or none in the system settings
            "sound" to (found?.sound != null),
            "ownSound" to (found?.sound == soundUri(app)),
            "vibration" to found?.shouldVibrate(),
            "lockscreen" to found?.lockscreenVisibility,
            "bypassDnd" to found?.canBypassDnd(),
        )
    }

    override fun loud(): List<AlertMessage> = manager.activeNotifications.mapNotNull { active ->
        val tag = active.tag ?: return@mapNotNull null
        if (active.id != NOTIFICATION_ID || active.notification.channelId == CHANNEL_INFO) return@mapNotNull null
        val extras = active.notification.extras
        val title = extras.getCharSequence(Notification.EXTRA_TITLE)?.toString()
        val body = extras.getCharSequence(Notification.EXTRA_TEXT)?.toString()
        if (tag == AlertPayload.TEST_ID) {
            AlertMessage.Test(0, title.orEmpty(), body.orEmpty(), "")
        } else {
            AlertPayload.listed(tag, extras.getString(EXTRA_ORDER_UUID), extras.getString(EXTRA_STORE_ID), title, body)
        }
    }

    override fun cancelAll() {
        for (active in manager.activeNotifications) {
            val tag = active.tag
            if (active.id == NOTIFICATION_ID && tag != null) manager.cancel(tag, NOTIFICATION_ID)
        }
    }

    override fun told(message: AlertMessage) {
        AlertRuntime.listener?.alert(message)
    }

    fun notificationsEnabled(): Boolean = manager.areNotificationsEnabled()

    fun interruptionFilter(): Int = manager.currentInterruptionFilter

    private fun ringing(channel: String, tag: String, message: AlertMessage): Notification.Builder {
        val title = if (message is AlertMessage.Test) R.string.alert_test_title else R.string.alert_ring_title
        val body = if (message is AlertMessage.Test) R.string.alert_test_body else R.string.alert_ring_body
        return base(channel, tag, message, title, body)
            .setCategory(Notification.CATEGORY_ALARM)
            // The server stops repeating and the last repeat dies by itself: no ring outlives its alert by more
            // than this (4.2: TTL 30 s + 45 s). A duration, counted by the system: no clock of ours.
            .setTimeoutAfter(AlertLimits.RING_TIMEOUT_MS)
    }

    private fun base(channel: String, tag: String, message: AlertMessage, title: Int, body: Int): Notification.Builder {
        val text = message.body.ifEmpty { app.getString(body) }
        val builder = Notification.Builder(app, channel)
            .setSmallIcon(R.drawable.ic_stat_alert)
            .setContentTitle(message.title.ifEmpty { app.getString(title) })
            .setContentText(text)
            .setStyle(Notification.BigTextStyle().bigText(text))
            // The title and the body are the server's words for the lock screen: order number, branch, type
            // (section 3 "Push matni"). Nothing else of the payload is ever put into a notification.
            .setVisibility(Notification.VISIBILITY_PUBLIC)
            .setColor(COLOR)
            .setAutoCancel(true)
            .setShowWhen(true)
            .setContentIntent(open(tag, message))
            .addExtras(ids(message))
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            builder.setForegroundServiceBehavior(Notification.FOREGROUND_SERVICE_IMMEDIATE)
        }
        return builder
    }

    /** The alert's ids travel with its notification: [loud] reads them back, also in a later process. */
    private fun ids(message: AlertMessage) = Bundle().apply {
        if (message is AlertMessage.Ring) {
            putString(EXTRA_ORDER_UUID, message.orderUuid)
            putString(EXTRA_STORE_ID, message.storeId)
        }
    }

    /** A tap opens the app with the alert's ids; no action button (no request is ever sent from the background). */
    private fun open(tag: String, message: AlertMessage): PendingIntent {
        val intent = Intent(app, MainActivity::class.java)
            .setAction(AlertPayload.ACTION_OPEN)
            // one PendingIntent per alert: the extras of two alerts must not overwrite each other
            .setData(Uri.fromParts("rizqim-alert", tag, null))
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP)
            .putExtra(EXTRA_ALERT_ID, tag)
            .putExtra(EXTRA_EVENT, eventOf(message))
        if (message is AlertMessage.Ring) {
            intent.putExtra(EXTRA_ORDER_UUID, message.orderUuid).putExtra(EXTRA_STORE_ID, message.storeId)
        }
        return PendingIntent.getActivity(app, 0, intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
    }

    private fun attributes(usage: Int): AudioAttributes =
        AudioAttributes.Builder().setUsage(usage).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()

    companion object {
        const val CHANNEL_ALARM = "partner_order_alert_v1"
        const val CHANNEL_PLAIN = "partner_order_alert_plain_v1"
        const val CHANNEL_SERVICE = "partner_order_alert_service_v1"
        const val CHANNEL_INFO = "partner_order_info_v1"

        /** One id; the tag (the alert's id, or `test`) tells the notifications apart. */
        const val NOTIFICATION_ID = 4801

        /** The id of the fallback service's own notification (a foreground notification has no tag). */
        const val SERVICE_NOTIFICATION_ID = 4802

        const val EXTRA_ALERT_ID = "alert_id"
        const val EXTRA_ORDER_UUID = "order_uuid"
        const val EXTRA_STORE_ID = "store_id"
        const val EXTRA_EVENT = "event"

        private const val COLOR = 0xFFE8590C.toInt()
        private val VIBRATION = longArrayOf(0, 500, 250, 500, 250, 900)

        fun soundUri(context: Context): Uri =
            Uri.parse("${ContentResolver.SCHEME_ANDROID_RESOURCE}://${context.packageName}/raw/order_alert")

        /** The volume a ring on [path] plays at; 0: it is not heard. */
        fun pathVolume(context: Context, path: String): Int {
            val audio = context.getSystemService(Context.AUDIO_SERVICE) as AudioManager
            if (path != AlertModes.PATH_PLAIN) return audio.getStreamVolume(AudioManager.STREAM_ALARM)
            if (audio.ringerMode != AudioManager.RINGER_MODE_NORMAL) return 0
            return audio.getStreamVolume(AudioManager.STREAM_NOTIFICATION)
        }

        fun eventOf(message: AlertMessage): String = when (message) {
            is AlertMessage.Ring -> "ring"
            is AlertMessage.Stop -> "stop"
            is AlertMessage.Test -> "test"
        }
    }
}
