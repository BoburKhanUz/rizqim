package uz.rizqim.partner.alert

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

/** One sound while the app is open, and never none on the way in or out (docs/PHASE8_PLAN.md 4.2, Q3). */
class InAppRingTest {
    @get:Rule
    val tmp = TemporaryFolder()

    private fun phone() = Phone(tmp.newFolder())

    @Test
    fun inFrontThePushAndTheListMakeOneSound() {
        val p = phone()
        p.open()
        assertEquals(0, p.sounds())
        // the push first, the list a moment later
        assertEquals("silent_front", p.push(ring("41", 1)))
        assertEquals(1, p.sounds())
        assertEquals("playing", p.handler.list(listOf(open("41")), emptyList()))
        assertEquals(1, p.sounds())
        // the repeat, and a second alert: still the one sound, never started again
        p.push(ring("41", 2))
        p.push(ring("42", 1))
        p.handler.list(listOf(open("41"), open("42")), emptyList())
        assertEquals(1, p.sounds())
        assertEquals(1, p.sound.starts)
        assertTrue(p.effects.ringing().isEmpty())
        assertEquals("quiet", p.effects.shown["42"]?.kind)
        // one of the two is answered: the other rings on; the last one ends it
        p.handler.closed("41", true)
        assertEquals(1, p.sounds())
        p.handler.closed("42", true)
        assertEquals(0, p.sounds())
        assertTrue(p.effects.shown.isEmpty())
        assertFalse(p.sound.watched)
        assertEquals(listOf("playing", "off"), p.sound.states)
    }

    @Test
    fun theListAloneRingsWhenNoPushEverCame() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41")), emptyList())
        assertEquals(1, p.sounds())
        // the list without it: over
        p.handler.list(emptyList(), emptyList())
        assertEquals(0, p.sounds())
    }

    @Test
    fun aRingingNotificationIsTakenOverWhenTheAppComesToTheScreen() {
        val p = phone()
        p.push(ring("41", 1))
        p.push(ring("42", 1))
        assertEquals(setOf("41", "42"), p.effects.ringing())
        p.open()
        assertTrue(p.effects.ringing().isEmpty())
        assertTrue(p.sound.playing)
        assertEquals(1, p.sounds())
        // a process that knew nothing of them (the app was killed while they rang) reads them from the system
        val q = phone()
        q.effects.shown["7"] = FakeEffects.Shown("alarm", "a", "b", "alarm")
        q.open()
        assertEquals("quiet", q.effects.shown["7"]?.kind)
        assertTrue(q.sound.playing)
    }

    @Test
    fun theAppOnScreenWithoutItsWindowLeavesTheNotificationRinging() {
        // Dart is still loading: visible, but nobody said that the window is there
        val p = phone()
        p.push(ring("41", 1))
        p.handler.appOpened()
        assertEquals(setOf("41"), p.effects.ringing())
        assertFalse(p.sound.playing)
        // now it is
        p.front = true
        p.handler.windowReady()
        assertEquals(1, p.sounds())
        assertTrue(p.sound.playing)
    }

    @Test
    fun leavingTheScreenHandsTheSoundToTheNotifications() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41")), emptyList())
        p.push(ring("42", 1))
        p.leave()
        assertFalse(p.sound.playing)
        assertEquals(setOf("41", "42"), p.effects.ringing())
        assertEquals("Yangi buyurtma #A41", p.effects.shown["41"]?.title)
        // back: one sound again
        p.open()
        assertEquals(1, p.sounds())
        assertTrue(p.sound.playing)
        // nothing open: leaving rings nothing
        p.handler.closed("41", true)
        p.handler.closed("42", true)
        p.leave()
        assertEquals(0, p.sounds())
        // and none of it counted as a delivery
        assertEquals(1, p.receipts().size)
    }

    @Test
    fun aPushInTheMomentTheAppLeavesIsHeardWhicheverComesFirst() {
        // the push saw the app in front, then the app left
        val p = phone()
        p.open()
        p.push(ring("41", 1))
        p.leave()
        assertEquals(setOf("41"), p.effects.ringing())
        // the app left, its work is still queued, and the push comes in between
        val q = phone()
        q.open()
        q.handler.list(listOf(open("40")), emptyList())
        q.front = false
        assertEquals("rang", q.push(ring("41", 1)))
        q.handler.appLeft()
        assertEquals(setOf("40", "41"), q.effects.ringing())
        assertFalse(q.sound.playing)
        // left and back before the work ran: nothing is handed over, the app rings on
        val r = phone()
        r.open()
        r.handler.list(listOf(open("41")), emptyList())
        r.handler.appLeft()
        assertTrue(r.sound.playing)
        assertEquals(1, r.sounds())
    }

    @Test
    fun whatMustStayQuietIsNotHandedOver() {
        val p = phone()
        p.open()
        // 41 is being accepted, 42 was muted here
        p.handler.list(emptyList(), listOf("41", "42"))
        assertEquals("silent_front", p.push(ring("41", 1)))
        assertEquals("silent_front", p.push(ring("42", 1)))
        assertEquals(0, p.sounds())
        // the accept had no result: it is heard again
        p.handler.list(listOf(open("41")), listOf("42"))
        assertEquals(1, p.sounds())
        p.leave()
        assertEquals(setOf("41"), p.effects.ringing())
    }

    @Test
    fun muteAndStopEndItForThatAlertOnly() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41"), open("42")), emptyList())
        p.handler.mute("41")
        assertEquals(1, p.sounds())
        p.push(stop("42"))
        assertEquals(0, p.sounds())
        assertEquals(listOf("stop"), p.effects.told.map { if (it is AlertMessage.Stop) "stop" else "other" })
        // the notice of the stop stays when the list says a moment later that the alert is over
        p.handler.closed("42", true)
        assertEquals("info", p.effects.shown["42"]?.kind)
        assertEquals("muted", p.push(ring("41", 9)))
        assertEquals("stopped", p.push(ring("42", 9)))
        assertEquals(0, p.sounds())
    }

    @Test
    fun aKnownEndSilencesTheRepeatsAnUnknownOneDoesNot() {
        val p = phone()
        p.push(ring("41", 1))
        p.push(ring("42", 1))
        p.handler.closed("41", true)
        p.handler.closed("42", false)
        assertEquals(0, p.sounds())
        assertTrue(p.effects.shown.isEmpty())
        assertEquals("stopped", p.push(ring("41", 2)))
        assertEquals("rang", p.push(ring("42", 2)))
    }

    @Test
    fun noSoundInDoNotDisturbOrACallAndItComesBackByItself() {
        val p = phone()
        p.open()
        p.dnd = true
        assertEquals("dnd", p.handler.list(listOf(open("41")), emptyList()))
        assertEquals(0, p.sounds())
        p.dnd = false
        p.handler.tick()
        assertEquals(1, p.sounds())
        p.inCall = true
        p.handler.tick()
        assertEquals(0, p.sounds())
        assertEquals("call", p.handler.inAppState())
        // leaving in a call, or in Do Not Disturb: a notification without a sound
        p.leave()
        assertEquals("carried", p.effects.shown["41"]?.kind)
        p.inCall = false
        p.open()
        assertEquals(1, p.sounds())
        p.dnd = true
        p.leave()
        assertEquals("quiet", p.effects.shown["41"]?.kind)
        assertEquals(0, p.sounds())
        // volume zero is said, and the sound plays on for whoever turns it up
        val q = phone()
        q.open()
        q.volume = 0
        assertEquals("volume", q.handler.list(listOf(open("41")), emptyList()))
        assertTrue(q.sound.playing)
        q.volume = 3
        q.handler.tick()
        assertEquals("playing", q.handler.inAppState())
        assertEquals(1, q.sound.starts)
    }

    @Test
    fun aPushTheListNeverSpeaksOfEndsLikeANotification() {
        val p = phone()
        p.open()
        p.push(ring("41", 1))
        repeat(44) { p.handler.tick() }
        assertEquals(1, p.sounds())
        // the repeat renews it
        p.push(ring("41", 2))
        repeat(44) { p.handler.tick() }
        assertEquals(1, p.sounds())
        p.handler.tick()
        assertEquals(0, p.sounds())
        assertEquals(45_000L, InAppRing.PUSH_TICKS * 1000L)
        assertEquals(AlertLimits.RING_TIMEOUT_MS, InAppRing.PUSH_TICKS * 1000L)
    }

    @Test
    fun aPlayerThatFailsGivesTheSoundToTheNotifications() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41")), emptyList())
        p.handler.soundFailed()
        assertFalse(p.sound.playing)
        assertEquals(setOf("41"), p.effects.ringing())
        assertEquals("failed", p.handler.inAppState())
        // the list again does not take the ringing notification away, a new alert rings the same way
        p.handler.list(listOf(open("41"), open("42")), emptyList())
        assertEquals(setOf("41", "42"), p.effects.ringing())
        assertEquals("rang", p.push(ring("43", 1)))
        assertFalse(p.sound.playing)
        // the next time the app is opened it tries again
        p.leave()
        p.open()
        assertEquals(1, p.sounds())
        assertTrue(p.sound.playing)
    }

    @Test
    fun aNotificationTheSystemListedLateIsStillTakenOver() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41")), emptyList())
        // posted just before the app came, not in the system's list then
        p.effects.shown["41"] = FakeEffects.Shown("alarm", "a", "b", "alarm")
        p.handler.tick()
        assertEquals(1, p.sounds())
    }

    @Test
    fun signedOutNothingRingsWhateverStillArrives() {
        val p = phone()
        p.push(ring("41", 1))
        p.handler.signedIn(false)
        assertEquals(0, p.sounds())
        assertTrue(p.effects.shown.isEmpty())
        assertEquals("signed_out", p.push(ring("41", 2)))
        assertEquals("signed_out", p.push(test(5)))
        assertEquals("signed_out", p.push(stop("41")))
        // in any order with "forget", after a restart, and the app told the same server
        p.handler.forget()
        p.restart()
        assertEquals("signed_out", p.push(ring("50", 1)))
        assertTrue(p.effects.shown.isEmpty())
        // the ring was not used up: signed in again the repeat rings
        p.handler.signedIn(true)
        assertEquals("rang", p.push(ring("50", 1)))
        // a ring somebody makes on the phone itself (the field test) is theirs to hear
        p.handler.signedIn(false)
        assertEquals("rang", p.push(ring("L1", 1), source = "local"))
        // another server's app never inherits it
        p.handler.signedIn(false)
        p.handler.server("staging.rizqim.uz")
        assertEquals("rang", p.push(ring("51", 1)))
    }

    @Test
    fun signedOutWithoutAConnectionThePhoneStaysSilentAfterItsProcessDied() {
        // the flag is written before the request that never got through; then Android kills the app
        val p = phone()
        p.handler.server("api.rizqim.uz")
        p.handler.signedIn(false)
        p.restart()
        assertEquals("signed_out", p.push(ring("41", 1)))
        assertEquals(0, p.sounds())
        // the app is opened again, says its server, and nobody signs in
        p.restart()
        p.handler.server("api.rizqim.uz")
        p.open()
        assertEquals("signed_out", p.push(ring("41", 2)))
        assertEquals(0, p.sounds())
        p.leave()
        p.restart()
        assertEquals("signed_out", p.push(ring("42", 1)))
        // the next sign-in the server accepted: also durable
        p.handler.forget()
        p.handler.signedIn(true)
        p.restart()
        assertEquals("rang", p.push(ring("43", 1)))
    }

    @Test
    fun whatIsTakenOverIsToldToTheOpenAppOnce() {
        val p = phone()
        p.effects.shown["41"] = FakeEffects.Shown("alarm", "a", "b", "alarm")
        p.open()
        p.handler.tick()
        assertEquals(listOf("41"), p.effects.told.map { it.tag() })
    }

    @Test
    fun forgetEndsEverySoundOfThePersonWhoLeft() {
        val p = phone()
        p.open()
        p.handler.list(listOf(open("41")), emptyList())
        p.handler.forget()
        assertEquals(0, p.sounds())
        p.leave()
        assertEquals(0, p.sounds())
        val q = phone()
        q.push(ring("41", 1))
        q.handler.forget()
        assertEquals(0, q.sounds())
    }

    @Test
    fun aTestSaysWhetherTheScreenWasLocked() {
        val p = phone()
        p.locked = true
        assertEquals("rang", p.push(test(10)))
        assertEquals(listOf("test_locked", "test", "10"), p.notes()[0].slice(4..6))
        p.locked = false
        p.open()
        assertNull(p.effects.shown["test"])
        assertEquals("silent_front", p.push(test(11)))
        assertEquals("test_unlocked", p.notes()[1][4])
        assertEquals(1, p.sounds())
        p.handler.mute("test")
        assertEquals(0, p.sounds())
        // an unreadable lock is not claimed; a ring made on the phone is no test of the delivery
        p.broken.add("locked")
        p.push(test(12))
        assertEquals("test_unlocked", p.notes()[2][4])
        p.push(test(13), source = "local")
        assertEquals(3, p.notes().size)
    }

    @Test
    fun theOpenAppHearsOfNewRingsStopsAndTestsOnly() {
        val p = phone()
        p.push(ring("41", 1))
        p.push(ring("41", 1))
        p.push(stop("41"))
        p.push(ring("41", 2))
        p.push(test(1))
        assertEquals(listOf("41", "41", "test"), p.effects.told.map { it.tag() })
    }

    @Test
    fun anAlertOfTheListIsReadWithThePayloadsPatterns() {
        assertNull(AlertPayload.listed("test", null, null, "a", "b"))
        assertNull(AlertPayload.listed("4;1", null, null, "a", "b"))
        assertNull(AlertPayload.listed(null, null, null, "a", "b"))
        val odd = AlertPayload.listed("41", "<x>", "7a", "a\nb", null)!!
        assertEquals(listOf("", "", "a b", ""), listOf(odd.orderUuid, odd.storeId, odd.title, odd.body))
    }
}
