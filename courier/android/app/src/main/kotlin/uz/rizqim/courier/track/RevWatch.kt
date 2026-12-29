package uz.rizqim.courier.track

enum class RevNews {
    NONE,

    /** The app reads its lists again (when its engine is alive). */
    REFRESH,

    /** The same, and nobody looks at the app: a general notification says that there is news. */
    ALERT,
}

/**
 * `rev` of the answers: a number that moves when something of this courier changed on the server, the courier's own
 * steps included. Those must not ring the phone: the first answer after the app has left the screen still belongs to
 * what was done on it.
 */
class RevWatch {
    private var known: String? = null
    private var settled = false

    fun onReply(rev: String?, visible: Boolean): RevNews {
        if (rev == null) return RevNews.NONE
        val changed = known != null && known != rev
        val alert = changed && !visible && settled
        known = rev
        settled = !visible
        return if (alert) RevNews.ALERT else if (changed) RevNews.REFRESH else RevNews.NONE
    }
}
