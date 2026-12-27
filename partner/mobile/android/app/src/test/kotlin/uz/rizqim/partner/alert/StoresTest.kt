package uz.rizqim.partner.alert

import java.io.File
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class StoresTest {
    @get:Rule
    val tmp = TemporaryFolder()

    private fun receipt(seq: Long, outcome: String = "rang") = Receipt(
        receivedAt = 1_800_000_000_000L + seq,
        sinceBoot = 60_000L + seq,
        boot = "7",
        event = "ring",
        alertId = "41",
        seq = seq,
        outcome = outcome,
        shown = true,
        audible = true,
        priority = "high",
        originalPriority = "high",
        dnd = false,
        front = false,
        path = "alarm",
        v2 = 0,
        flutter = false,
        sentAt = "2026-12-27T10:15:00+05:00",
        source = "fcm",
    )

    @Test
    fun theSeenStoreSurvivesANewProcess() {
        val file = File(tmp.newFolder(), "alert/seen.txt")
        val first = SeenStore(file)
        assertEquals(SeenStore.Admit.NEW, first.admit("41", 5))
        assertTrue(first.stop("42"))
        assertFalse(first.stop("42"))
        val second = SeenStore(file)
        assertEquals(SeenStore.Admit.DUPLICATE, second.admit("41", 5))
        assertEquals(SeenStore.Admit.NEW, second.admit("41", 6))
        assertEquals(SeenStore.Admit.STOPPED, second.admit("42", 1))
        assertTrue(second.isStopped("42"))
        assertFalse(second.isStopped("41"))
    }

    @Test
    fun aHalfWrittenSeenFileKeepsItsWholeLines() {
        val file = File(tmp.newFolder(), "seen.txt")
        // the power went while the last line was being written; a line of rubbish is in the middle
        file.writeText("A;41;5;0;.\nA;42;3;1;.\n\u0000\u0000garbage\nA;43;x;0;.\nA;44;2;7;.\nA;45;9;0")
        val store = SeenStore(file)
        assertEquals(2, store.size())
        assertEquals(SeenStore.Admit.DUPLICATE, store.admit("41", 5))
        assertEquals(SeenStore.Admit.STOPPED, store.admit("42", 4))
        // the cut alert is simply unknown: its next ring rings (never the other way round)
        assertEquals(SeenStore.Admit.NEW, store.admit("45", 9))
        // and the file is whole again
        assertEquals("A;41;5;0;.\nA;42;3;1;.\nA;45;9;0;.\n", file.readText())
    }

    @Test
    fun aLeftoverTemporaryFileOfAKilledWriteIsIgnored() {
        val dir = tmp.newFolder()
        val file = File(dir, "seen.txt")
        SeenStore(file).admit("41", 5)
        // the process died between writing the temporary file and renaming it
        File(dir, "seen.txt.tmp").writeText("A;41;9;1")
        val store = SeenStore(file)
        assertEquals(SeenStore.Admit.DUPLICATE, store.admit("41", 5))
        assertEquals(SeenStore.Admit.NEW, store.admit("41", 6))
        assertEquals("A;41;6;0;.\n", file.readText())
    }

    @Test
    fun anUnreadableOrForeignSeenFileStartsEmptyAndNeverThrows() {
        val dir = tmp.newFolder()
        for ((name, content) in listOf(
            "empty" to "",
            "binary" to String(ByteArray(4096) { (it * 31).toByte() }, Charsets.ISO_8859_1),
            "json" to "{\"41\": 5}",
            "big" to "A;41;5;0;.\n".repeat(60_000),
        )) {
            val file = File(dir, name)
            file.writeText(content)
            assertEquals(name, SeenStore.Admit.NEW, SeenStore(file).admit("900", 1))
        }
        // a file far larger than a hundred lines is not ours: nothing of it is believed, however well formed
        val big = File(dir, "big2")
        big.writeText("A;41;5;1;.\n" + "A;42;5;0;.\n".repeat(60_000))
        assertTrue(big.length() > 256 * 1024)
        val unread = SeenStore(big)
        assertEquals(0, unread.size())
        assertEquals(SeenStore.Admit.NEW, unread.admit("41", 1))
        assertEquals(SeenStore.Admit.NEW, unread.admit("42", 5))
        assertTrue(big.length() < 100)
        // just under the limit it is read
        val small = File(dir, "small")
        small.writeText("A;41;5;1;.\n" + "A;42;5;0;.\n".repeat(20_000))
        assertTrue(small.length() < 256 * 1024)
        assertEquals(SeenStore.Admit.STOPPED, SeenStore(small).admit("41", 9))
        // the path is a directory: nothing can be read or written, and the store still answers from memory
        val folder = File(dir, "folder").also { it.mkdirs() }
        val store = SeenStore(folder)
        assertEquals(SeenStore.Admit.NEW, store.admit("41", 1))
        assertEquals(SeenStore.Admit.DUPLICATE, store.admit("41", 1))
        assertTrue(store.stop("41"))
        assertEquals(SeenStore.Admit.STOPPED, store.admit("41", 2))
    }

    @Test
    fun theSeenStoreKeepsTheLastHundredAlerts() {
        val file = File(tmp.newFolder(), "seen.txt")
        val store = SeenStore(file)
        store.stop("first")
        for (i in 1..99) store.admit("a$i", 1)
        assertEquals(100, store.size())
        assertTrue(store.isStopped("first"))
        store.admit("a100", 1)
        assertEquals(100, store.size())
        assertFalse(store.isStopped("first"))
        assertEquals(100, file.readLines().size)
        // an alert that rings again moves to the end and outlives the ones after it
        store.admit("a1", 2)
        for (i in 101..198) store.admit("a$i", 1)
        assertEquals(SeenStore.Admit.DUPLICATE, store.admit("a1", 2))
        assertEquals(SeenStore.Admit.DUPLICATE, SeenStore(file).admit("a1", 2))
    }

    @Test
    fun theReceiptLineIsTheOneTheAppReads() {
        val file = File(tmp.newFolder(), "alert/receipts.txt")
        val log = ReceiptLog(file)
        assertTrue(log.add(receipt(3)))
        assertTrue(log.note(Stamp(7, 8, "9"), "v2_failed", "41", 3))
        assertEquals(
            "R;1800000000003;60003;7;ring;41;3;rang;1;1;high;high;0;0;alarm;0;0;2026-12-27T10:15:00+05:00;fcm;.\n" +
                "N;7;8;9;v2_failed;41;3;.\n",
            log.read(),
        )
    }

    @Test
    fun theReceiptLogSurvivesANewProcessAndACutLastLine() {
        val file = File(tmp.newFolder(), "receipts.txt")
        ReceiptLog(file).add(receipt(1))
        // the process died in the middle of the second line
        file.appendText("R;1800000000002;60002;7;ring;41;2;ra")
        val log = ReceiptLog(file)
        log.add(receipt(3))
        val whole = log.read().split('\n').filter { it.endsWith(";.") }
        // the cut line stays alone and unterminated; the lines before and after it are intact
        assertEquals(listOf("R;1800000000001;", "R;1800000000003;"), whole.map { it.substring(0, 16) })
        assertTrue(log.read().contains("\nR;1800000000002;60002;7;ring;41;2;ra\n"))
        log.add(receipt(4))
        assertEquals(1, log.read().split('\n').count { it.startsWith("R;1800000000004;") && it.endsWith(";.") })
        log.removeFirst(1)
        assertFalse(log.read().contains("R;1800000000001;"))
        assertTrue(log.read().contains("R;1800000000004;"))
        log.clear()
        assertEquals("", log.read())
        assertFalse(file.exists())
    }

    @Test
    fun aFullReceiptLogDropsItsOlderHalf() {
        val file = File(tmp.newFolder(), "receipts.txt")
        val log = ReceiptLog(file, maxBytes = 2_000)
        // until it is full nothing is dropped
        var full = 0L
        while (file.length() < 2_000) log.add(receipt(++full))
        assertEquals(full.toInt(), ReceiptLog.countLines(log.read()))
        // the line that finds it full drops the older half, not everything: about half of the lines stay
        log.add(receipt(full + 1))
        val kept = ReceiptLog.countLines(log.read())
        assertTrue("$kept of $full", kept in (full / 2 - 1).toInt()..(full / 2 + 2).toInt())
        assertTrue(kept >= 8)
        assertTrue(log.read().startsWith("R;${1_800_000_000_000L + full + 2 - kept};"))
        for (i in full + 2..200L) log.add(receipt(i))
        assertTrue(file.length() < 2_200)
        val lines = log.read().split('\n').filter { it.endsWith(";.") }
        assertTrue(lines.size in 8..30)
        assertTrue(lines.last().startsWith("R;1800000000200;"))
        assertFalse(log.read().contains("R;1800000000001;"))
    }

    @Test
    fun nothingFreeFormCanBeWrittenToTheReceiptLog() {
        val file = File(tmp.newFolder(), "receipts.txt")
        val log = ReceiptLog(file)
        log.add(receipt(1).copy(alertId = "41;x\ny", outcome = "Dilnoza +998 90 123", sentAt = "a;b c\n", source = "fcm\u0000"))
        log.note(Stamp(1, 2, "3;\n4"), "x;y\nz Karim", "4;1\n", 1)
        assertEquals(
            "R;1800000000001;60001;7;ring;41xy;1;Dilnoza+99890123;1;1;high;high;0;0;alarm;0;0;abc;fcm;.\n" +
                "N;1;2;34;xyzKarim;41;1;.\n",
            log.read(),
        )
    }

    @Test
    fun anUnwritableReceiptLogNeverThrows() {
        val folder = File(tmp.newFolder(), "folder").also { it.mkdirs() }
        val log = ReceiptLog(folder)
        assertFalse(log.add(receipt(1)))
        assertEquals("", log.read())
        log.removeFirst(3)
        log.clear()
    }

    @Test
    fun aLineIsCountedTheSameWayOnBothSides() {
        // The Dart side reads the journal, sends it and then asks to drop "the first n lines"
        // (partner_data: ReceiptJournal.countLines, test/receipt_journal_test.dart holds this very text): a line is
        // a piece between line ends that closes with `;.`. A cut line and an empty one are no lines.
        val text = "R;1;2;3;ring;41;1;rang;1;1;high;high;0;0;alarm;0;0;;fcm;.\n" +
            "N;1;2;3;v2_playing;41;1;.\n" +
            "R;1800000000002;60002;7;ring;41;2;ra\n" +
            "\n" +
            "garbage;.\n" +
            "R;5;6;7;stop;41;0;replaced;1;0;high;high;0;0;alarm;0;0;;fcm;.\n" +
            "N;9;9;9;cut"
        assertEquals(4, ReceiptLog.countLines(text))
        assertEquals(0, ReceiptLog.countLines(""))
        val file = File(tmp.newFolder(), "receipts.txt")
        file.writeText(text)
        val log = ReceiptLog(file)
        log.removeFirst(3)
        // the first three lines went, and the cut one that stood between them with them
        assertEquals("R;5;6;7;stop;41;0;replaced;1;0;high;high;0;0;alarm;0;0;;fcm;.\n", log.read())
        log.removeFirst(0)
        assertEquals(1, ReceiptLog.countLines(log.read()))
        log.removeFirst(5)
        assertEquals("", log.read())
    }

    @Test
    fun theSeenStoreKeepsItsServerAndWhatWasMutedHere() {
        val file = File(tmp.newFolder(), "seen.txt")
        val first = SeenStore(file)
        assertTrue(first.enter("api.rizqim.uz"))
        first.admit("41", 2)
        first.mute("41")
        first.stop("42")
        assertEquals("S;api.rizqim.uz;.\nA;41;2;2;.\nA;42;0;1;.\n", file.readText())
        val second = SeenStore(file)
        assertFalse(second.enter("api.rizqim.uz"))
        assertEquals(SeenStore.Admit.MUTED, second.check("41", 3, false))
        assertEquals(SeenStore.Admit.STOPPED, second.check("42", 1, false))
        // a stop outranks a mute, a mute never undoes a stop
        second.stop("41")
        second.mute("42")
        assertEquals(SeenStore.Admit.STOPPED, second.check("41", 3, false))
        assertEquals(SeenStore.Admit.STOPPED, second.check("42", 1, false))
        // check alone remembers nothing
        assertEquals(SeenStore.Admit.NEW, second.check("50", 1, false))
        assertEquals(SeenStore.Admit.NEW, second.check("50", 1, false))
        assertEquals(2, second.size())
        // another server, or the same one after a sign-in: empty
        assertTrue(second.enter("staging.rizqim.uz"))
        assertEquals(0, second.size())
        assertEquals("S;staging.rizqim.uz;.\n", file.readText())
        second.admit("41", 1)
        second.clear()
        assertEquals(0, SeenStore(file).size())
        assertFalse(SeenStore(file).enter("staging.rizqim.uz"))
        // only an equal number is a repeat for the test event
        val third = SeenStore(file)
        assertEquals(SeenStore.Admit.NEW, third.admit("test", 500, exact = true))
        assertEquals(SeenStore.Admit.DUPLICATE, third.admit("test", 500, exact = true))
        assertEquals(SeenStore.Admit.NEW, third.admit("test", 400, exact = true))
        assertEquals(SeenStore.Admit.NEW, third.admit("41", 7))
        assertEquals(SeenStore.Admit.DUPLICATE, third.admit("41", 6))
        // a write that fails is reported once, to whoever asks
        assertFalse(third.takeWriteFailure())
        val broken = SeenStore(File(tmp.newFolder(), "dir").also { File(it, "taken").apply { parentFile.mkdirs() }.writeText("x") })
        broken.admit("41", 1)
        assertTrue(broken.takeWriteFailure())
        assertFalse(broken.takeWriteFailure())
    }

    /** The app read the journal and is sending it; a push in between makes the file halve itself. */
    @Test
    fun linesThatWereNeverReadSurviveAHalvingBetweenReadAndDrop() {
        val file = File(tmp.newFolder(), "receipts.txt")
        val log = ReceiptLog(file, maxBytes = 2_000)
        var n = 0L
        while (file.length() < 2_000) log.add(receipt(++n))
        val read = ReceiptLog.countLines(log.read())
        // This one halves the file: a part of what was read is gone already
        log.add(receipt(++n))
        val left = ReceiptLog.countLines(log.read())
        assertTrue(left < read)
        log.add(receipt(++n))
        log.removeFirst(read)
        val kept = ReceiptLog.whole(log.read()).map { it.split(';')[6].toLong() }
        assertEquals(listOf(n - 1, n), kept)
        // The next round counts from zero again
        log.add(receipt(++n))
        log.removeFirst(2)
        assertEquals(1, ReceiptLog.countLines(log.read()))
    }
}
