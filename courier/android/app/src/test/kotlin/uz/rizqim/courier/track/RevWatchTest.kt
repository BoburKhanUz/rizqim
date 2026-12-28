package uz.rizqim.courier.track

import org.junit.Assert.assertEquals
import org.junit.Test

/** `rev` of an answer: the app reads its lists again, and a phone whose screen is elsewhere says that there is news. */
class RevWatchTest {
    private val watch = RevWatch()

    @Test
    fun `nothing known, nothing new`() {
        assertEquals(RevNews.NONE, watch.onReply(null, visible = false))
        assertEquals(RevNews.NONE, watch.onReply("1", visible = true))
        assertEquals(RevNews.NONE, watch.onReply("1", visible = true))
        // null is "not known", not "changed"
        assertEquals(RevNews.NONE, watch.onReply(null, visible = true))
        assertEquals(RevNews.NONE, watch.onReply("1", visible = true))
    }

    @Test
    fun `a change on a visible app only refreshes it`() {
        watch.onReply("1", visible = true)
        assertEquals(RevNews.REFRESH, watch.onReply("2", visible = true))
        assertEquals(RevNews.NONE, watch.onReply("2", visible = true))
    }

    @Test
    fun `in the background it is also said aloud, except for what the courier did just before leaving`() {
        watch.onReply("1", visible = true)
        // "Oldim" was pressed, the navigator opened, the answer comes now
        assertEquals(RevNews.REFRESH, watch.onReply("2", visible = false))
        assertEquals(RevNews.NONE, watch.onReply("2", visible = false))
        assertEquals(RevNews.ALERT, watch.onReply("3", visible = false))
        assertEquals(RevNews.NONE, watch.onReply("3", visible = false))
        assertEquals(RevNews.ALERT, watch.onReply("4", visible = false))
        // back in the app: seen
        assertEquals(RevNews.REFRESH, watch.onReply("5", visible = true))
        assertEquals(RevNews.REFRESH, watch.onReply("6", visible = false))
    }
}
