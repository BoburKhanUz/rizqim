package uz.rizqim.partner.alert

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class AlertHandlerTest {
    @get:Rule
    val tmp = TemporaryFolder()

    private fun phone() = Phone(tmp.newFolder())

    @Test
    fun aNewRingRingsOnTheAlarmChannelWithTheServersWords() {
        val p = phone()
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals(setOf("41"), p.effects.ringing())
        assertEquals(
            FakeEffects.Shown("alarm", "Yangi buyurtma #A12", "Chilonzor filiali · yetkazish", "alarm"),
            p.effects.shown["41"],
        )
        assertEquals(0, p.effects.serviceStarts)
    }

    @Test
    fun theSameOrAnOlderSeqOfAnAlertDoesNotRing() {
        val p = phone()
        assertEquals("rang", p.push(ring("41", 3)))
        assertEquals("duplicate", p.push(ring("41", 3)))
        assertEquals("duplicate", p.push(ring("41", 2)))
        assertEquals("duplicate", p.push(ring("41", 1)))
        assertEquals(listOf("alarm:41"), p.effects.calls)
        // the next repeat rings again, and another alert has its own counter
        assertEquals("rang", p.push(ring("41", 4)))
        assertEquals("rang", p.push(ring("42", 1)))
        assertEquals(listOf("alarm:41", "alarm:41", "alarm:42"), p.effects.calls)
    }

    @Test
    fun aRingAfterStopDoesNotRingWhateverItsSeq() {
        val p = phone()
        p.push(ring("41", 1))
        assertEquals("replaced", p.push(stop("41")))
        for (seq in listOf(1L, 2L, 3L, 99L)) assertEquals("stopped", p.push(ring("41", seq)))
        assertTrue(p.effects.ringing().isEmpty())
        // a stop that arrives before any ring of its alert (the ring was late) silences it too
        assertEquals("replaced", p.push(stop("50")))
        assertEquals("stopped", p.push(ring("50", 1)))
        assertTrue(p.effects.ringing().isEmpty())
    }

    @Test
    fun stopReplacesTheAlarmWithAQuietVisibleNotice() {
        val p = phone()
        p.push(ring("41", 1))
        assertEquals("alarm", p.effects.shown["41"]?.kind)
        p.push(stop("41"))
        // the same tag: the ringing notification is gone, the notice is in its place and makes no sound
        assertEquals(FakeEffects.Shown("info", "#A12", "#A12: Ali qabul qildi"), p.effects.shown["41"])
        assertTrue(p.effects.ringing().isEmpty())
        assertEquals(listOf("alarm:41", "service_stop:41", "info:41"), p.effects.calls)
        // every stop is visible, also a second one and one for an alert this phone never rang for (FCM deprioritises
        // an app whose high-priority messages show nothing)
        p.push(stop("41"))
        p.push(stop("77"))
        assertEquals("info", p.effects.shown["77"]?.kind)
        assertEquals(3, p.effects.calls.count { it.startsWith("info:") })
        assertEquals(listOf("1", "1", "1"), p.receipts().filter { it.f("event") == "stop" }.map { it.f("shown") })
    }

    @Test
    fun movingThePhoneClockByAnHourChangesNothing() {
        val script: List<Map<String, String?>> = listOf(
            ring("41", 1), ring("41", 1), ring("41", 2), ring("42", 1), stop("41"), ring("41", 3), test(1), test(1),
            ring("42", 2, "sent_at" to "2020-01-01T00:00:00Z"),
            ring("42", 3, "sent_at" to "2099-01-01T00:00:00Z"),
        )
        val hour = 3_600_000L
        val results = ArrayList<Triple<List<String?>, List<String>, List<String>>>()
        // the clock stands still, runs an hour ahead, an hour behind, and jumps back and forth between pushes
        for (offsets in listOf(listOf(0L), listOf(hour), listOf(-hour), listOf(hour, -hour, 0L, 25 * hour))) {
            val p = phone()
            val outcomes = script.mapIndexed { i, push ->
                p.clock = 1_800_000_000_000L + offsets[i % offsets.size]
                p.push(push)
            }
            results.add(Triple(outcomes, p.effects.calls.toList(), p.receiptsWithoutTime()))
        }
        assertEquals(
            listOf<String?>(
                "rang", "duplicate", "rang", "rang", "replaced", "stopped", "rang", "duplicate", "rang", "rang",
            ),
            results[0].first,
        )
        for (other in results.drop(1)) assertEquals(results[0], other)
    }

    @Test
    fun noSourceFileOfTheRulesReadsAClock() {
        // The proof above runs the code; this one reads it: the rules have no way to ask what time it is. The one
        // clock is the handler's `now`, and its only use is the journal's first field.
        val main = java.io.File("src/main/kotlin/uz/rizqim/partner/alert")
        val clockWords = Regex("currentTimeMillis|nanoTime|elapsedRealtime|uptimeMillis|java\\.time|Date\\(|Calendar|Instant|Clock")
        for (name in listOf("AlertPayload.kt", "SeenStore.kt", "ReceiptLog.kt", "AlertHandler.kt", "InAppRing.kt")) {
            val source = java.io.File(main, name).readText()
            assertNull("$name reads a clock", clockWords.find(source)?.value)
        }
        val handler = java.io.File(main, "AlertHandler.kt").readText()
        assertEquals(1, Regex("\\bnow\\(\\)").findAll(handler).count())
        assertTrue(handler.contains("val stamp = now()"))
        // and what it gives goes into a journal line: three fields of a receipt or of a note, nothing else
        assertEquals(3, Regex("stamp\\.(wall|sinceBoot|boot)").findAll(handler).count())
        assertEquals(1, Regex("log\\.note\\(stamp,").findAll(handler).count())
        assertEquals(8, Regex("\\bstamp\\b").findAll(handler).count())
        // `sent_at` goes to the journal and nowhere else: nothing compares it, parses it or branches on it
        for (name in listOf("AlertHandler.kt", "AlertPayload.kt")) {
            val source = java.io.File(main, name).readText()
            assertFalse(name, Regex("sentAt\\s*[<>]|sentAt\\.(to|compare|parse)|if\\s*\\([^)]*sentAt").containsMatchIn(source))
        }
    }

    @Test
    fun priorityThatIsNotHighOpensNoV2Service() {
        val p = phone()
        p.v2 = true
        assertEquals("rang", p.push(ring("41", 1), priority = PushPriority.NORMAL))
        assertEquals("rang", p.push(ring("41", 2), priority = PushPriority.UNKNOWN))
        assertEquals(0, p.effects.serviceStarts)
        assertFalse(p.effects.calls.any { it.startsWith("service:") })
        // V1 stays: the channel sound rings, and the journal shows the downgrade (sent high, delivered normal)
        assertEquals(listOf("alarm:41", "alarm:41"), p.effects.calls)
        assertEquals(listOf("normal", "high", "0"), p.receipts()[0].f("priority", "originalPriority", "v2"))
        // with high priority the service plays the sound and the channel alarm is not posted on top of it; whether
        // it was heard is known only once the player has started (a note of the service says so)
        assertEquals("v2_pending", p.push(ring("41", 3)))
        assertEquals(1, p.effects.serviceStarts)
        assertEquals(listOf("alarm:41", "alarm:41", "carried:41", "service:41"), p.effects.calls)
        assertEquals(listOf("1", "1", "0"), p.receipts()[2].f("v2", "shown", "audible"))
    }

    @Test
    fun aRefusedV2ServiceFallsBackToTheChannelSound() {
        val p = phone()
        p.v2 = true
        p.effects.refuseService = true
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals(setOf("41"), p.effects.ringing())
        assertEquals(listOf("2", "1", "1"), p.receipts()[0].f("v2", "shown", "audible"))
    }

    @Test
    fun aPhoneThatIsNotOnV2NeverStartsTheService() {
        val p = phone()
        p.push(ring("41", 1))
        p.push(test(1))
        assertFalse(p.effects.calls.any { it.startsWith("service:") })
    }

    @Test
    fun stopEndsTheV2Sound() {
        val p = phone()
        p.v2 = true
        p.push(ring("41", 1))
        assertTrue(p.effects.serviceRunning)
        p.push(stop("41"))
        assertFalse(p.effects.serviceRunning)
        assertEquals("info", p.effects.shown["41"]?.kind)
    }

    @Test
    fun theStopOfAnotherAlertLeavesTheV2SoundPlaying() {
        val p = phone()
        p.v2 = true
        p.push(ring("41", 1))
        p.push(stop("42"))
        assertEquals(setOf("41"), p.effects.wanted)
        p.handler.mute("43")
        assertEquals(setOf("41"), p.effects.wanted)
        p.handler.mute("41")
        assertFalse(p.effects.serviceRunning)
    }

    @Test
    fun withTheOwnCheckOffDoNotDisturbIsLeftToTheSystemAndStillRecorded() {
        // field test only (4.8: "tekshiruv o'chirilganda tizim nima qilishi ham yoziladi")
        val p = phone()
        p.dnd = true
        p.dndCheck = false
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals(setOf("41"), p.effects.ringing())
        assertEquals(listOf("rang", "1"), p.receipts()[0].f("outcome", "dnd"))
    }

    @Test
    fun withTheAppInFrontTheNotificationIsSilent() {
        val p = phone()
        p.front = true
        p.v2 = true
        assertEquals("silent_front", p.push(ring("41", 1)))
        assertEquals("quiet", p.effects.shown["41"]?.kind)
        assertTrue(p.effects.ringing().isEmpty())
        assertEquals(0, p.effects.serviceStarts)
        assertEquals(listOf("silent_front", "1", "0", "0", "1"), p.receipts()[0].f("outcome", "shown", "audible", "dnd", "front"))
        // the app goes to the background: the next repeat rings; it comes back: the one after replaces the alarm
        p.front = false
        p.v2 = false
        assertEquals("rang", p.push(ring("41", 2)))
        assertEquals(setOf("41"), p.effects.ringing())
        p.front = true
        assertEquals("silent_front", p.push(ring("41", 3)))
        assertTrue(p.effects.ringing().isEmpty())
    }

    @Test
    fun inDoNotDisturbTheNotificationIsSilentAndDndIsRecorded() {
        val p = phone()
        p.dnd = true
        p.v2 = true
        assertEquals("silent_dnd", p.push(ring("41", 1)))
        assertEquals("silent_dnd", p.push(test(1)))
        assertEquals("quiet", p.effects.shown["41"]?.kind)
        assertEquals("quiet", p.effects.shown["test"]?.kind)
        assertTrue(p.effects.ringing().isEmpty())
        assertEquals(0, p.effects.serviceStarts)
        for (line in p.receipts()) assertEquals(listOf("silent_dnd", "1", "0", "1"), line.f("outcome", "shown", "audible", "dnd"))
        // Do Not Disturb is switched off: the next repeat rings, and the journal says so
        p.dnd = false
        p.v2 = false
        assertEquals("rang", p.push(ring("41", 2)))
        assertEquals("0", p.receipts().last().f("dnd"))
        // the filters of NotificationManager: 1 = all (rings), 2 priority, 3 none, 4 alarms; 0 = unknown rings
        assertEquals(listOf(false, false, true, true, true, false), (0..5).map(AlertModels::isDnd))
    }

    @Test
    fun theTestEventRingsOnceItsRepeatDoesNot() {
        val p = phone()
        // The server numbers a test by its epoch milliseconds: only the very same message again is dropped. A lower
        // number rings too (a server whose clock went back, another server's test), and so does the first one again
        assertEquals("rang", p.push(test(1_798_365_600_123)))
        assertEquals("duplicate", p.push(test(1_798_365_600_123)))
        assertEquals("rang", p.push(test(1_798_365_590_000)))
        assertEquals("duplicate", p.push(test(1_798_365_590_000)))
        assertEquals("rang", p.push(test(1_798_365_600_123)))
        assertEquals("rang", p.push(test(2)))
        assertEquals(4, p.effects.calls.count { it == "alarm:test" })
        // no stop exists for a test, and one that is muted by hand rings at the next test
        p.handler.mute("test")
        assertEquals("rang", p.push(test(3)))
        // a ring keeps the stricter rule
        assertEquals("rang", p.push(ring("41", 5)))
        assertEquals("duplicate", p.push(ring("41", 4)))
        // a real alert cannot be named like the test's own key
        assertEquals("bad", p.push(ring("test", 5)))
        assertEquals("bad", p.push(stop("test")))
    }

    @Test
    fun muteSilencesTheRepeatsOfThatAlertOnly() {
        val p = phone()
        p.push(ring("41", 1))
        p.push(ring("42", 1))
        p.handler.mute("41")
        assertEquals("muted", p.push(ring("41", 2)))
        assertEquals("rang", p.push(ring("42", 2)))
        assertEquals(setOf("42"), p.effects.ringing())
    }

    @Test
    fun theSoundChannelOfThePhoneIsUsedAndJournalled() {
        val p = phone()
        p.path = "plain"
        p.push(ring("41", 1))
        assertEquals("plain", p.effects.shown["41"]?.path)
        assertEquals("plain", p.receipts()[0].f("path"))
    }

    @Test
    fun aBlockedChannelIsJournalledAsNotShown() {
        val p = phone()
        p.effects.blocked = true
        // notifications or the channel are off (the permission was refused): posted, never `rang`
        assertEquals("blocked", p.push(ring("41", 1)))
        assertEquals("blocked", p.push(test(1)))
        for (line in p.receipts()) assertEquals(listOf("blocked", "0", "0"), line.f("outcome", "shown", "audible"))
        // a stop that nobody sees is journalled as not shown too
        p.push(stop("41"))
        assertEquals(listOf("replaced", "0"), p.receipts().last().f("outcome", "shown"))
    }

    @Test
    fun otherPushesOfTheAppAreNotTouched() {
        val p = phone()
        assertNull(p.push(mapOf("type" to "order_updates", "order_uuid" to "x")))
        assertNull(p.push(mapOf("event" to "ring", "alert_id" to "41", "seq" to "1")))
        assertNull(p.push(emptyMap()))
        assertNull(p.push(null))
        assertTrue(p.effects.calls.isEmpty())
        assertTrue(p.receipts().isEmpty())
        assertFalse(p.seenFile.exists())
    }

    @Test
    fun malformedUnknownAndOversizedPayloadsNeverThrowAndNeverRing() {
        val p = phone()
        val huge = "x".repeat(100_000)
        val bad: List<Map<String, String?>> = listOf(
            mapOf("type" to "order_alert"),
            mapOf("type" to "order_alert", "event" to null),
            mapOf("type" to "order_alert", "event" to "ring"),
            ring("41", 1) + ("seq" to "abc"),
            ring("41", 1) + ("seq" to "-1"),
            ring("41", 1) + ("seq" to "0"),
            ring("41", 1) + ("seq" to "1.5"),
            ring("41", 1) + ("seq" to "99999999999999999999999"),
            ring("41", 1) + ("seq" to null),
            ring("41", 1) + ("alert_id" to ""),
            ring("41", 1) + ("alert_id" to "41;1;.\nA;42"),
            ring("41", 1) + ("alert_id" to huge),
            ring("41", 1) + ("alert_id" to null),
            ring("41", 1) + ("title" to huge),
            ring("41", 1) + (huge to "1"),
            ring("41", 1) + (1..100).associate { "k$it" to "v" },
            stop("41") + ("alert_id" to "../../etc"),
            mapOf("type" to "order_alert", "event" to "test"),
            mapOf("type" to "order_alert", "event" to "test", "seq" to "x"),
        )
        for (push in bad) assertEquals(push.keys.take(4).toString(), "bad", p.push(push))
        for (event in listOf("escalate", "RING", "ring ", "", "stop\u0000")) {
            assertEquals("unknown", p.push(mapOf("type" to "order_alert", "event" to event, "alert_id" to "41", "seq" to "1")))
        }
        assertTrue(p.effects.calls.isEmpty())
        assertFalse(p.seenFile.exists())
        assertEquals(bad.size + 5, p.receipts().size)
        // nothing of a bad payload is written: its lines carry the event name and the phone's own state only
        for (line in p.receipts()) {
            assertEquals(20, line.size)
            assertEquals("", line.f("alertId"))
            assertEquals("0", line.f("seq"))
        }
        assertTrue(p.logFile.length() < 4_000)
        // and the phone still rings for the next good push
        assertEquals("rang", p.push(ring("41", 1)))
    }

    @Test
    fun strangeButReadableFieldsAreCutDownNotRefused() {
        val p = phone()
        val long = "Ж".repeat(1000)
        assertEquals(
            "rang",
            p.push(
                ring("41", 1) + mapOf(
                    "title" to "  Yangi\nbuyurtma\u0000 #A12\t ",
                    "body" to long,
                    "kind" to "SOMETHING NEW",
                    "order_uuid" to "not a uuid",
                    "sent_at" to "yesterday; DROP",
                ),
            ),
        )
        val shown = p.effects.shown["41"]!!
        assertEquals("Yangi buyurtma  #A12", shown.title)
        assertEquals(AlertPayload.MAX_BODY, shown.body.length)
        assertEquals("", p.receipts()[0].f("sentAt"))
        // a missing title and body are the app's own words, decided where the notification is built
        assertEquals("rang", p.push(ring("42", 1) - "title" - "body"))
        assertEquals(FakeEffects.Shown("alarm", "", "", "alarm"), p.effects.shown["42"])
    }

    @Test
    fun aSystemThatThrowsIsSurvivedAndJournalled() {
        val p = phone()
        p.effects.explode = true
        assertEquals("error", p.push(ring("41", 1)))
        assertEquals("error", p.push(stop("41")))
        assertEquals(listOf("error", "error"), p.receipts().map { it.f("outcome") })
        p.effects.explode = false
        assertEquals("rang", p.push(ring("42", 1)))
        // the notification that could not be posted did not use up its number: the same message again rings
        // (the stop above was for 41, so 43 shows it)
        p.effects.explode = true
        assertEquals("error", p.push(ring("43", 1)))
        p.effects.explode = false
        assertEquals("rang", p.push(ring("43", 1)))
        assertEquals("duplicate", p.push(ring("43", 1)))
    }

    @Test
    fun noCustomerDataReachesANotificationOrAFile() {
        val p = phone()
        val secrets = mapOf(
            "customer_name" to "Dilnoza Karimova",
            "customer_phone" to "+998901234567",
            "phone" to "+998935550011",
            "address" to "Yunusobod 4-mavze 12-uy",
            "total" to "185000.00",
            "comment" to "domofon ishlamaydi",
            "items" to "Osh x2",
        )
        p.push(ring("41", 1) + secrets)
        p.push(ring("41", 2) + secrets)
        p.push(stop("41") + secrets)
        p.push(test(1) + secrets)
        p.push(mapOf("type" to "order_alert", "event" to "new_event") + secrets)
        val files = p.dir.walkTopDown().filter { it.isFile }.toList()
        assertEquals(setOf("seen.txt", "receipts.txt"), files.map { it.name }.toSet())
        // every notification that was ever posted (not only the ones still on screen), and everything the handler
        // handed to the notifier with them
        assertEquals(4, p.effects.history.size)
        val written = files.joinToString("\n") { it.readText() } + p.effects.history.joinToString("\n") +
            p.effects.extras.joinToString("\n")
        for (value in secrets.values + secrets.keys) {
            assertFalse(value, written.contains(value))
        }
        // not the order either: the short code, the order's uuid, the store and the branch are not written to disk,
        // and the notification shows the server's title and body and nothing else of the payload
        val disk = files.joinToString("\n") { it.readText() }
        for (value in listOf("A12", "0b9c2f6e", "Chilonzor", "Ali", "accept;", "Yangi")) assertFalse(value, disk.contains(value))
        assertEquals("A;41;2;1;.\nA;test;1;0;.\n", p.seenFile.readText())
        for (line in p.receipts()) {
            assertTrue(line.joinToString(";"), line.all { field -> field.all { it.isLetterOrDigit() || it in "_-:.+" } })
        }
    }

    @Test
    fun aKilledProcessStillKnowsWhatItSawAndWhatWasStopped() {
        val p = phone()
        p.push(ring("41", 2))
        p.push(ring("42", 1))
        p.push(stop("42"))
        p.restart()
        assertEquals("duplicate", p.push(ring("41", 2)))
        assertEquals("duplicate", p.push(ring("41", 1)))
        assertEquals("stopped", p.push(ring("42", 9)))
        assertTrue(p.effects.calls.isEmpty())
        assertEquals("rang", p.push(ring("41", 3)))
        // the journal of the first process is still there, followed by the second one's lines
        assertEquals(listOf("rang", "rang", "replaced", "duplicate", "duplicate", "stopped", "rang"), p.receipts().map { it.f("outcome") })
    }

    @Test
    fun theModelListDecidesV2ByManufacturerAndModel() {
        assertTrue(AlertModels.v2Models.isEmpty())
        val list = listOf("xiaomi/redmi note 12", "tecno/*")
        assertTrue(AlertModels.usesV2("Xiaomi", "Redmi Note 12", list))
        assertFalse(AlertModels.usesV2("Xiaomi", "Redmi Note 13", list))
        assertTrue(AlertModels.usesV2("TECNO", "KI5q", list))
        assertFalse(AlertModels.usesV2(null, null, list))
        assertFalse(AlertModels.usesV2("samsung", "SM-A155F"))
        // an entry without `*` is the whole name, never the beginning of one
        assertFalse(AlertModels.usesV2("Xiaomi", "Redmi Note 12 Pro", list))
        assertFalse(AlertModels.usesV2("Xiaomi", "Redmi Note 12S", list))
        assertTrue(AlertModels.usesV2(" xiaomi ", " redmi note 12 ", list))
    }

    // ---- review of H0-A ----

    @Test
    fun theSeenStoreBelongsToOneServerAndOneSignIn() {
        val p = phone()
        p.handler.server("api.rizqim.uz")
        p.push(ring("41", 1))
        p.push(stop("41"))
        // within one server a ring after stop never rings, also in a new process and when the app says the same
        // server again (every start does)
        assertEquals("stopped", p.push(ring("41", 2)))
        p.restart()
        p.handler.server("api.rizqim.uz")
        assertEquals("stopped", p.push(ring("41", 3)))
        // another server numbers its alerts from 1 as well: its alert 41 is another alert
        p.handler.server("staging.rizqim.uz")
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals("duplicate", p.push(ring("41", 1)))
        p.restart()
        assertEquals("duplicate", p.push(ring("41", 1)))
        // sign-in and sign-out start empty too (another person, another store)
        p.push(stop("41"))
        p.handler.forget()
        assertEquals("rang", p.push(ring("41", 1)))
        p.restart()
        p.handler.server("staging.rizqim.uz")
        assertEquals("duplicate", p.push(ring("41", 1)))
        // the server's name is cleaned before it reaches the file
        p.handler.server("evil;1;.\nA;9;9;1")
        assertTrue(p.seenFile.readText(), p.seenFile.readLines().all { it.isEmpty() || it.count { c -> c == ';' } == 2 })
    }

    @Test
    fun everyLineCarriesTheTimeSinceBootAndWhichBootItWas() {
        val p = phone()
        p.sinceBoot = 5_000
        p.boot = "12"
        p.push(ring("41", 1))
        // the wall clock is set back an hour, the phone keeps running
        p.clock -= 3_600_000
        p.sinceBoot = 35_000
        p.push(ring("41", 2))
        p.push(stop("41"))
        assertEquals(listOf("1800000000000", "5000", "12"), p.receipts()[0].f("receivedAt", "sinceBoot", "boot"))
        assertEquals(listOf("1799996400000", "35000", "12"), p.receipts()[1].f("receivedAt", "sinceBoot", "boot"))
        assertEquals(listOf("35000", "12"), p.receipts()[2].f("sinceBoot", "boot"))
    }

    @Test
    fun rangMeansThatItCouldBeHeard() {
        val p = phone()
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals(listOf("rang", "1", "1"), p.receipts()[0].f("outcome", "shown", "audible"))
        // the channel was lowered or lost its sound, or the volume is at zero: on screen, and not a ring
        p.effects.muffled = true
        assertEquals("inaudible", p.push(ring("41", 2)))
        assertEquals("inaudible", p.push(test(1)))
        for (line in p.receipts().drop(1)) assertEquals(listOf("inaudible", "1", "0"), line.f("outcome", "shown", "audible"))
        // what the notifier reads at post time: notifications on, importance (3 default, 4 high), a sound, a volume
        assertTrue(AlertModels.audible(true, 4, true, 5))
        assertTrue(AlertModels.audible(true, 3, true, 1))
        assertFalse(AlertModels.audible(false, 4, true, 5))
        assertFalse(AlertModels.audible(true, 2, true, 5))
        assertFalse(AlertModels.audible(true, 0, true, 5))
        assertFalse(AlertModels.audible(true, null, true, 5))
        assertFalse(AlertModels.audible(true, 4, false, 5))
        assertFalse(AlertModels.audible(true, 4, true, 0))
    }

    @Test
    fun inV2EveryAlertHasItsOwnNotificationAndTheServiceEndsWithTheLastOne() {
        val p = phone()
        p.v2 = true
        p.push(ring("41", 1))
        p.push(ring("42", 1))
        assertEquals(listOf("carried", "carried"), listOf(p.effects.shown["41"]?.kind, p.effects.shown["42"]?.kind))
        assertEquals("Yangi buyurtma #A12", p.effects.shown["41"]?.title)
        assertEquals(setOf("41", "42"), p.effects.wanted)
        // the later one is stopped: the earlier one goes on ringing, under its own notification
        p.push(stop("42"))
        assertEquals(setOf("41"), p.effects.wanted)
        assertTrue(p.effects.serviceRunning)
        assertEquals(listOf("carried", "info"), listOf(p.effects.shown["41"]?.kind, p.effects.shown["42"]?.kind))
        // and the other way round
        p.push(ring("43", 1))
        p.push(stop("41"))
        assertEquals(setOf("43"), p.effects.wanted)
        p.push(stop("43"))
        assertFalse(p.effects.serviceRunning)
    }

    @Test
    fun thePersonCanSilenceV2AndTheNextRepeatRingsAgain() {
        val p = phone()
        p.v2 = true
        p.push(ring("41", 1))
        p.push(ring("42", 1))
        // a tap or a swipe on one alert's notification ends that alert's sound, and is not a stop
        p.handler.silence("41")
        assertEquals(setOf("42"), p.effects.wanted)
        assertEquals("v2_pending", p.push(ring("41", 2)))
        assertEquals(setOf("42", "41"), p.effects.wanted)
        // opening the app ends every sound; the alert is still unanswered, so its repeat rings again, and again
        // after the order was looked at
        p.handler.appOpened()
        assertFalse(p.effects.serviceRunning)
        assertEquals("v2_pending", p.push(ring("41", 3)))
        assertEquals("v2_pending", p.push(ring("42", 2)))
        assertEquals(setOf("41", "42"), p.effects.wanted)
        assertFalse(p.seenFile.readText().contains(";1;.") || p.seenFile.readText().contains(";2;."))
    }

    @Test
    fun aTestRingEndsWhenTheAppIsOpened() {
        val p = phone()
        p.push(test(1))
        p.push(ring("41", 1))
        assertEquals(setOf("test", "41"), p.effects.ringing())
        p.handler.appOpened()
        // the test is over (the person is in the app to press "Eshitdim"); the order's alarm is not touched
        assertEquals(setOf("41"), p.effects.ringing())
        assertNull(p.effects.shown["test"])
        assertEquals("rang", p.push(test(2)))
    }

    @Test
    fun aNormalBuildIgnoresTheFieldTestSwitches() {
        // whatever a field-test build left in the preferences, or a rooted phone wrote there
        assertEquals(AlertModes("alarm", "auto", true), AlertModels.modes(false, "plain", "on", false))
        assertEquals(AlertModes("alarm", "auto", true), AlertModels.modes(false, null, null, null))
        assertEquals(AlertModes("plain", "on", false), AlertModels.modes(true, "plain", "on", false))
        assertEquals(AlertModes("alarm", "off", true), AlertModels.modes(true, "loud", "off", null))
        assertEquals(AlertModes("alarm", "auto", true), AlertModels.modes(true, null, "maybe", null))
    }

    @Test
    fun aRepeatOfAnAlertMutedOnThisPhoneKeepsItsQuietNotification() {
        val p = phone()
        p.push(ring("41", 1))
        p.handler.mute("41")
        // the notification stays, without its sound
        assertEquals(FakeEffects.Shown("quiet", "Yangi buyurtma #A12", "Chilonzor filiali · yetkazish"), p.effects.shown["41"])
        assertTrue(p.effects.ringing().isEmpty())
        // the person swiped it away; the repeat brings it back, quietly, and never as an alarm
        p.effects.cancel("41")
        assertEquals("muted", p.push(ring("41", 2)))
        assertEquals("quiet", p.effects.shown["41"]?.kind)
        assertEquals(listOf("muted", "1", "0"), p.receipts().last().f("outcome", "shown", "audible"))
        assertEquals(1, p.effects.calls.count { it == "alarm:41" })
        // survives a new process; the server's stop then takes its place
        p.restart()
        assertEquals("muted", p.push(ring("41", 3)))
        assertEquals("replaced", p.push(stop("41")))
        assertEquals("stopped", p.push(ring("41", 4)))
        assertEquals("info", p.effects.shown["41"]?.kind)
    }

    @Test
    fun aConditionThatCannotBeReadIsTakenAsTheOneThatRings() {
        for (name in listOf("front", "dnd", "dndCheck", "v2", "path", "inCall", "flutter")) {
            val p = phone()
            // every state that would make the phone quiet, and one read of it throws
            p.front = name == "front"
            p.dnd = name == "dnd"
            p.v2 = name == "v2" || name == "inCall"
            p.inCall = name == "inCall"
            p.path = "plain"
            p.broken.add(name)
            val outcome = p.push(ring("41", 1))
            if (name == "inCall") {
                // a call that cannot be seen is no call: V2 plays
                assertEquals(name, "v2_pending", outcome)
                assertEquals(name, 1, p.effects.serviceStarts)
            } else {
                assertEquals(name, "rang", outcome)
                assertEquals(name, setOf("41"), p.effects.ringing())
                assertEquals(name, if (name == "path") "alarm" else "plain", p.effects.shown["41"]?.path)
            }
        }
        // Do Not Disturb on and the app's own rule unreadable: the rule is in force (the product's value)
        val p = phone()
        p.dnd = true
        p.dndCheck = false
        p.broken.add("dndCheck")
        assertEquals("silent_dnd", p.push(ring("41", 1)))
        // everything unreadable at once
        val q = phone()
        q.broken.addAll(listOf("front", "dnd", "dndCheck", "v2", "path", "inCall", "flutter"))
        assertEquals("rang", q.push(ring("41", 1)))
    }

    @Test
    fun anExceptionOnANewRingStillTriesABareAlarm() {
        val p = phone()
        // the first notification throws (a vendor's system chokes on the text, the style, the channel)
        p.effects.explodeTimes = 1
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals(FakeEffects.Shown("alarm", "", "", "alarm"), p.effects.shown["41"])
        assertEquals(listOf("rang", "1", "1"), p.receipts()[0].f("outcome", "shown", "audible"))
        assertEquals("duplicate", p.push(ring("41", 1)))
        // the same when the quiet notification or the V2 one throws: silence is never the answer to an error
        for (state in listOf("dnd", "front", "v2")) {
            val q = phone()
            q.dnd = state == "dnd"
            q.front = state == "front"
            q.v2 = state == "v2"
            q.effects.explodeTimes = 1
            assertEquals(state, "rang", q.push(ring("41", 1)))
            assertEquals(state, setOf("41"), q.effects.ringing())
        }
        // a test too
        val t = phone()
        t.effects.explodeTimes = 1
        assertEquals("rang", t.push(test(1)))
        assertEquals(setOf("test"), t.effects.ringing())
        // a dropped ring is not turned into an alarm by an error
        val d = phone()
        d.push(ring("41", 1))
        d.handler.mute("41")
        d.effects.explodeTimes = 1
        assertEquals("error", d.push(ring("41", 2)))
        assertTrue(d.effects.ringing().isEmpty())
    }

    @Test
    fun v2RespectsThePathAndDoesNotPlayOverACall() {
        val p = phone()
        p.v2 = true
        p.path = "plain"
        p.push(ring("41", 1))
        assertEquals(listOf("plain"), p.effects.servicePaths)
        assertEquals("plain", p.receipts()[0].f("path"))
        // a call is on: the alert's notification (it vibrates) is posted, the player is not started
        p.inCall = true
        assertEquals("silent_call", p.push(ring("42", 1)))
        assertEquals("carried", p.effects.shown["42"]?.kind)
        assertEquals(1, p.effects.serviceStarts)
        assertEquals(listOf("silent_call", "1", "0", "0"), p.receipts()[1].f("outcome", "shown", "audible", "v2"))
        // the call ended: the repeat rings
        p.inCall = false
        assertEquals("v2_pending", p.push(ring("42", 2)))
        assertEquals(setOf("41", "42"), p.effects.wanted)
        // V1 the same: the channel that vibrates and has no sound
        p.v2 = false
        p.inCall = true
        assertEquals("silent_call", p.push(ring("43", 1)))
        assertEquals("carried", p.effects.shown["43"]?.kind)
        p.inCall = false
        assertEquals("rang", p.push(ring("43", 2)))
    }

    @Test
    fun theLimitsOfARingAndOfAStopNotice() {
        assertEquals(40_000L, AlertLimits.MAX_RING_MS)
        assertEquals(45_000L, AlertLimits.RING_TIMEOUT_MS)
        // "#A12: Ali qabul qildi" is read at a glance: two minutes, not ten
        assertEquals(120_000L, AlertLimits.STOP_NOTICE_MS)
        // the wake lock outlives the ring by a little and never by much
        assertTrue(AlertLimits.WAKE_LOCK_MS in (AlertLimits.MAX_RING_MS + 1)..(AlertLimits.MAX_RING_MS + 10_000))
    }

    @Test
    fun aRingKeepsItsStoreForALinkedAccount() {
        fun storeOf(data: Map<String, String?>) =
            ((AlertPayload.parse(data) as ParsedAlert.Ok).message as AlertMessage.Ring).storeId
        assertEquals("7", storeOf(ring("41", 1)))
        // unreadable or missing: the phone rings all the same
        assertEquals("", storeOf(ring("41", 1, "store_id" to "Osh Markazi")))
        assertEquals("", storeOf(ring("41", 1) - "store_id"))
    }

    @Test
    fun theOpenIntentIsReadWithThePayloadsPatterns() {
        val uuid = "0b9c2f6e-1d2a-4c3b-9e8f-a1b2c3d4e5f6"
        val open = AlertPayload.ACTION_OPEN
        assertEquals(
            mapOf("alertId" to "41", "event" to "ring", "orderUuid" to uuid, "storeId" to "7"),
            AlertPayload.opened(open, "41", "ring", uuid, "7", replayed = false),
        )
        assertEquals(
            mapOf("alertId" to "41", "event" to "stop", "orderUuid" to "", "storeId" to ""),
            AlertPayload.opened(open, "41", "stop", null, null, replayed = false),
        )
        assertEquals(
            mapOf("alertId" to "test", "event" to "test", "orderUuid" to "", "storeId" to ""),
            AlertPayload.opened(open, "test", "test", "", "", replayed = false),
        )
        // the same intent again (the task was brought back from the recents, the activity was recreated)
        assertNull(AlertPayload.opened(open, "41", "ring", uuid, "7", replayed = true))
        // another app cannot start the activity with this action (it is not exported for it), and still nothing
        // that is not of the payload's shape gets through
        assertNull(AlertPayload.opened("android.intent.action.MAIN", "41", "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(null, "41", "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, null, "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41;x", "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "../../etc", "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "x".repeat(41), "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41", "open", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41", null, uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41", "ring", "<script>", "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41", "ring", "https://evil.example/x", "7", replayed = false))
        assertNull(AlertPayload.opened(open, "test", "ring", uuid, "7", replayed = false))
        assertNull(AlertPayload.opened(open, "41", "ring", uuid, "7;x", replayed = false))
        assertNull(AlertPayload.opened(open, "41", "test", "", "7", replayed = false))
    }

    @Test
    fun aSeenStoreThatCannotBeWrittenIsJournalledOnceAndStillAnswers() {
        val p = phone()
        // the file's place is taken by a directory: nothing can be written there
        java.io.File(p.seenFile, "taken").also { it.parentFile.mkdirs() }.writeText("x")
        assertEquals("rang", p.push(ring("41", 1)))
        assertEquals("duplicate", p.push(ring("41", 1)))
        assertEquals("rang", p.push(ring("41", 2)))
        p.push(stop("41"))
        assertEquals("stopped", p.push(ring("41", 3)))
        assertEquals(listOf("seen_unwritable"), p.notes().map { it[4] })
        // a store that can be written leaves no note
        val q = phone()
        q.push(ring("41", 1))
        q.push(stop("41"))
        assertTrue(q.notes().isEmpty())
    }

    @Test
    fun theJournalSaysWhereThePushCameFromAndWhenItWasSent() {
        val p = phone()
        p.flutter = true
        p.push(ring("41", 1))
        p.push(test(1))
        p.push(ring("42", 1), source = "local")
        p.push(stop("42"), source = "local")
        p.flutter = false
        p.push(ring("41", 2))
        assertEquals(listOf("fcm", "fcm", "local", "local", "fcm"), p.receipts().map { it.f("source") })
        // `sent_at` of a ring and of a test, as sent; a stop has none
        assertEquals(
            listOf("2026-12-27T10:15:00+05:00", "2026-12-27T10:16:00+05:00", "2026-12-27T10:15:00+05:00", "", "2026-12-27T10:15:00+05:00"),
            p.receipts().map { it.f("sentAt") },
        )
        // whether the Flutter engine was in the process
        assertEquals(listOf("1", "1", "1", "1", "0"), p.receipts().map { it.f("flutter") })
    }

    @Test
    fun doNotDisturbComesBeforeTheAppBeingInFront() {
        val p = phone()
        p.dnd = true
        p.front = true
        assertEquals("silent_dnd", p.push(ring("41", 1)))
        assertEquals(listOf("silent_dnd", "1", "1"), p.receipts()[0].f("outcome", "dnd", "front"))
        p.dnd = false
        assertEquals("silent_front", p.push(ring("41", 2)))
    }

    /** The compulsory test on the locked screen: the Dart side lives on there and may ask for its end; it rings on. */
    @Test
    fun theTestOnTheLockedPhoneIsNotEndedByTheAppInTheBackground() {
        val phone = phone()
        phone.open()
        phone.leave()
        assertEquals("rang", phone.push(test(1)))
        phone.handler.mute("test")
        assertEquals(setOf("test"), phone.effects.ringing())
        phone.open()
        assertEquals(0, phone.sounds())
        // ... and so with the fallback service
        phone.leave()
        phone.v2 = true
        phone.push(test(2))
        phone.handler.mute("test")
        assertTrue(phone.effects.serviceRunning)
        phone.open()
        assertEquals(0, phone.sounds())
        // On the screen it is ended by hand
        phone.push(test(3))
        assertEquals(1, phone.sounds())
        phone.handler.mute("test")
        assertEquals(0, phone.sounds())
        assertNull(phone.effects.shown["test"])
    }

    @Test
    fun doNotDisturbThatBeginsDuringARingEndsItAndTheNoticeStays() {
        for (v2 in listOf(false, true)) {
            val phone = phone()
            phone.v2 = v2
            phone.push(ring("41", 1))
            phone.push(ring("42", 1))
            assertEquals(1, phone.sounds())
            phone.dnd = true
            phone.handler.phoneChanged()
            assertEquals(0, phone.sounds())
            assertEquals(setOf("41", "42"), phone.effects.shown.keys)
            assertEquals(setOf("quiet"), phone.effects.shown.values.map { it.kind }.toSet())
            // Nothing is forgotten: it is over, and the server repeats
            phone.dnd = false
            phone.handler.phoneChanged()
            assertEquals(0, phone.sounds())
            phone.push(ring("41", 2))
            assertEquals(1, phone.sounds())
        }
    }

    @Test
    fun aCallThatBeginsDuringARingEndsIt() {
        for (v2 in listOf(false, true)) {
            val phone = phone()
            phone.v2 = v2
            phone.push(ring("41", 1))
            phone.inCall = true
            phone.handler.phoneChanged()
            assertEquals(0, phone.sounds())
            assertEquals("Yangi buyurtma #A12", phone.effects.shown.getValue("41").title)
            phone.inCall = false
            phone.push(ring("41", 2))
            assertEquals(1, phone.sounds())
        }
    }

    @Test
    fun aChangeOfThePhoneThatSilencesNothingLeavesTheRing() {
        val phone = phone()
        phone.push(ring("41", 1))
        phone.handler.phoneChanged()
        assertEquals(1, phone.sounds())
        // The field test that leaves Do Not Disturb to the system
        phone.dnd = true
        phone.dndCheck = false
        phone.handler.phoneChanged()
        assertEquals(1, phone.sounds())
        // A state that cannot be read never silences
        phone.dndCheck = true
        phone.broken.addAll(listOf("dnd", "inCall"))
        phone.handler.phoneChanged()
        assertEquals(1, phone.sounds())
    }

    @Test
    fun theOpenAppGoesQuietAtOnceWithoutWaitingForItsSecond() {
        val phone = phone()
        phone.open()
        phone.push(ring("41", 1))
        assertTrue(phone.sound.playing)
        phone.dnd = true
        phone.handler.phoneChanged()
        assertFalse(phone.sound.playing)
        phone.dnd = false
        phone.handler.phoneChanged()
        assertTrue(phone.sound.playing)
    }
}
