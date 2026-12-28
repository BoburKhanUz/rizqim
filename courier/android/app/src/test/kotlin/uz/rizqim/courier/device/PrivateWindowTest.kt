package uz.rizqim.courier.device

import org.junit.Assert.assertEquals
import org.junit.Test

class PrivateWindowTest {
    private val flag = mutableListOf<Boolean>()
    private val window = PrivateWindow { flag += it }

    @Test
    fun followsWhatTheDartSideAsks() {
        window.ask(true)
        window.ask(false)
        window.ask(true)
        assertEquals(listOf(true, false, true), flag)
    }

    @Test
    fun aRepeatedAskDoesNotTouchTheWindow() {
        // clearing or setting the flag makes the window lay itself out again
        window.ask(false)
        assertEquals(emptyList<Boolean>(), flag)
        window.ask(true)
        window.ask(true)
        assertEquals(listOf(true), flag)
    }

    @Test
    fun whatIsNotAPlainNoIsPrivate() {
        window.ask(null)
        assertEquals(listOf(true), flag)
        window.ask("false")
        window.ask(0)
        assertEquals(listOf(true), flag)
    }
}
