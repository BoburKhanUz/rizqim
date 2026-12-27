package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNotNull;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;
import static uz.rizqim.app.session.SessionCoreTest.map;
import static uz.rizqim.app.session.SessionCoreTest.pair;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Map;
import java.util.TreeSet;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.Future;
import java.util.concurrent.TimeUnit;
import org.junit.After;
import org.junit.Test;

/**
 * WHOEVER SIGNED OUT IS NEVER SIGNED IN AGAIN, whenever the process dies: the core over the real vault, the disk looked at
 * after every step, and a new process started from what lay there.
 */
public class SignOutTest {

    /** One process of the app: everything but the disk and the phone's key begins anew with it. */
    private final class Process {

        final SessionCoreTest.FakeWire wire = new SessionCoreTest.FakeWire();
        final SealedVaultTest.Disk disk;
        final SealedVault vault;
        final SessionCore core;

        Process(SealedVaultTest.Disk disk) {
            this.disk = disk;
            vault = new SealedVault(disk, key);
            core = new SessionCore(wire, vault, "Pixel 8", "1.4.0") {
                void pause(long ms) {}
            };
        }

        void answer(int status, Map<String, Object> body) {
            wire.replies.add(new Wire.Reply(status, body, null));
        }

        void signIn(String access, String refresh, int person) {
            answer(200, pair(access, refresh, person));
            assertEquals(200, core.verify("+998901234567", "123456").get("status"));
            wire.sent.clear();
        }

        List<Object> toldTokens() {
            List<Object> tokens = new ArrayList<>();
            for (SessionCoreTest.Sent sent : new ArrayList<>(wire.sent)) if (sent.path.equals("/auth/logout")) tokens.add(sent.body.get("refresh_token"));
            return tokens;
        }

        String names() {
            return new TreeSet<>(disk.all().keySet()).toString();
        }
    }

    private final SealedVaultTest.PhoneKey key = new SealedVaultTest.PhoneKey();
    private final Process app = new Process(new SealedVaultTest.Disk());
    private final ExecutorService threads = Executors.newCachedThreadPool();

    @After
    public void stop() {
        threads.shutdownNow();
    }

    private static Map<String, Object> pairOf(String access, String refresh) {
        return pair(access, refresh, 7);
    }

    private interface Check {
        boolean holds();
    }

    private static void await(String what, Check check) throws InterruptedException {
        for (int i = 0; i < 400; i++) {
            if (check.holds()) return;
            Thread.sleep(5);
        }
        throw new AssertionError(what);
    }

    /** A refresh hangs; the person signs out. The refresh's answer comes when `app.wire.hold` is let go. */
    private Future<Map<String, Object>>[] signOutBehindAHangingRefresh() throws Exception {
        app.signIn("a1", "r1", 7);
        app.core.storeSet("person", "Aziz");
        app.core.storeSet("checkout-attempt:7", "phone and address");
        app.disk.landed.clear();
        app.wire.hold = new CountDownLatch(1);
        Future<Map<String, Object>> refresh = threads.submit(app.core::refresh);
        await("the refresh is on its way", () -> !app.wire.sent.isEmpty());
        Future<Map<String, Object>> out = threads.submit(app.core::signOut);
        await("nothing of the sign-out is on the disk while the refresh hangs", () -> !app.disk.landed.isEmpty());
        @SuppressWarnings("unchecked")
        Future<Map<String, Object>>[] both = new Future[] { refresh, out };
        return both;
    }

    @Test
    public void whileARefreshHangsThePhoneIsAlreadySignedOut() throws Exception {
        Future<Map<String, Object>>[] both = signOutBehindAHangingRefresh();
        assertFalse(both[1].isDone());
        assertEquals("[install, session/access, session/access_expires, session/device, session/refresh, signing_out]", app.names());
        for (Process seen : new Process[] { app, new Process(SealedVaultTest.Disk.of(app.disk.all())) }) {
            assertNull(seen.core.current());
            assertNull(seen.core.device().get("sessionDevice"));
            assertNull(seen.core.storeGet("person"));
            assertNull(seen.core.storeGet("checkout-attempt:7"));
        }

        app.answer(200, pairOf("a2", "r2"));
        app.answer(200, null);
        app.wire.hold.countDown();
        // The new pair is no session: it is the one to revoke
        assertEquals(map("state", "ended", "reason", null), both[0].get(5, TimeUnit.SECONDS));
        assertEquals(map("told", true), both[1].get(5, TimeUnit.SECONDS));
        assertEquals(Arrays.asList("r2"), app.toldTokens());
        assertEquals("[install]", app.names());
    }

    /** The process dies after each write of the whole way, with the server hearing of the sign-out and not. */
    @Test
    public void aProcessKilledAtAnyStepStartsSignedOutAndTheServerIsTold() throws Exception {
        for (boolean heard : new boolean[] { true, false }) { // the unheard one last: it stays in `app`
            Future<Map<String, Object>>[] both = signOutBehindAHangingRefresh();
            app.answer(200, pairOf("a2", "r2"));
            if (heard) app.answer(200, null);
            app.wire.hold.countDown();
            for (Future<Map<String, Object>> one : both) one.get(5, TimeUnit.SECONDS);
            app.wire.hold = null;

            List<Map<String, String>> steps = new ArrayList<>(app.disk.landed);
            assertTrue("steps: " + steps.size(), steps.size() >= 3);
            for (int step = 0; step < steps.size(); step++) {
                String where = "heard " + heard + ", killed after step " + step + " of " + steps.size();
                Process next = new Process(SealedVaultTest.Disk.of(steps.get(step)));
                assertNull(where, next.core.current());
                assertEquals(where, "ended", next.core.refresh().get("state"));
                assertTrue(where, next.wire.sent.isEmpty());

                next.core.resendSignOuts(); // no connection yet
                assertNull(where, next.core.current());
                Process later = new Process(SealedVaultTest.Disk.of(next.disk.all()));
                assertNull(where, later.core.current());
                later.answer(200, null);
                later.core.resendSignOuts();
                boolean last = heard && step == steps.size() - 1;
                // Killed before the new pair was written, the phone has the spent token: the server ends its whole family
                String token = step == 0 ? "r1" : "r2";
                assertEquals(where, last ? "[]" : "[" + token + "]", later.toldTokens().toString());
                assertEquals(where, "[install]", later.names());
            }
        }
    }

    @Test
    public void aSignOutThatWasCutOffIsFinishedBeforeTheNextPersonSignsIn() throws Exception {
        signOutBehindAHangingRefresh();
        Process next = new Process(SealedVaultTest.Disk.of(app.disk.all()));
        next.answer(200, null);
        next.answer(200, pair("b1", "q1", 8));
        assertEquals(200, next.core.verify("+998907654321", "123456").get("status"));
        assertEquals("/auth/logout", next.wire.sent.get(0).path);
        assertEquals("r1", next.wire.sent.get(0).body.get("refresh_token"));
        assertEquals("b1", next.core.current().get("accessToken"));
        // ... and stays signed in at the start after it
        next = new Process(SealedVaultTest.Disk.of(next.disk.all()));
        assertEquals("b1", next.core.current().get("accessToken"));
        next.core.resendSignOuts();
        assertTrue(next.wire.sent.isEmpty());
        app.wire.hold.countDown();
    }

    /** The app comes to the front while the refresh hangs: that must not sign the next person out, nor tell twice. */
    @Test
    public void aResumeMeanwhileChangesNothing() throws Exception {
        Future<Map<String, Object>>[] both = signOutBehindAHangingRefresh();
        Future<?> resumed = threads.submit(app.core::resendSignOuts);
        app.answer(200, pairOf("a2", "r2"));
        app.answer(200, null);
        app.wire.hold.countDown();
        assertEquals(map("told", true), both[1].get(5, TimeUnit.SECONDS));
        resumed.get(5, TimeUnit.SECONDS);
        assertEquals(Arrays.asList("r2"), app.toldTokens());
        app.signIn("b1", "q1", 8);
        assertEquals("b1", app.core.current().get("accessToken"));
    }

    /** Between the mark and the lock another call finishes the sign-out, and somebody else signs in: that is not who left. */
    @Test
    public void aSignOutFinishedByAnotherDoesNotTouchTheNextPerson() {
        Runnable[] between = { () -> {} };
        SessionCoreTest.FakeWire wire = new SessionCoreTest.FakeWire();
        SessionCore core = new SessionCore(wire, new SealedVault(new SealedVaultTest.Disk(), key) {
            @Override
            public void write(Map<String, String> changes) {
                super.write(changes);
                if (changes.get(SIGNING_OUT) != null) between[0].run();
            }
        }, "Pixel 8", "1.4.0");
        wire.replies.add(new Wire.Reply(200, pairOf("a1", "r1"), null));
        core.verify("+998901234567", "123456");
        between[0] = () -> {
            wire.replies.add(new Wire.Reply(200, null, null));
            core.resendSignOuts();
            wire.replies.add(new Wire.Reply(200, pair("b1", "q1", 8), null));
            assertEquals(200, core.verify("+998907654321", "123456").get("status"));
        };
        wire.sent.clear();
        assertEquals(map("told", true), core.signOut());
        assertEquals("b1", core.current().get("accessToken"));
        assertEquals("r1", wire.sent.get(0).body.get("refresh_token"));
        assertEquals(2, wire.sent.size());
    }

    @Test
    public void aRefreshTheServerRefusesMeanwhileLeavesNothingEither() throws Exception {
        Future<Map<String, Object>>[] both = signOutBehindAHangingRefresh();
        app.answer(401, map("data", map("reason", "refresh_expired")));
        app.wire.hold.countDown();
        assertEquals("ended", both[0].get(5, TimeUnit.SECONDS).get("state"));
        assertEquals(map("told", true), both[1].get(5, TimeUnit.SECONDS));
        assertEquals("[install]", app.names());
    }

    // --- a phone whose key does not work at that moment

    @Test
    public void aSignOutThePhoneCannotReadLeavesTheSealedTokenAndSendsItOnceItCan() {
        app.signIn("a1", "r1", 7);
        app.core.storeSet("person", "Aziz");
        Process next = new Process(SealedVaultTest.Disk.of(app.disk.all()));
        key.failures = 1000;
        assertEquals(map("told", false), next.core.signOut());
        assertTrue(next.wire.sent.isEmpty());
        // Left: the token that ends the session, sealed, behind the mark. Nothing of the person
        assertEquals("[failed_starts, install, session/refresh, signing_out]", next.names());
        assertFalse(next.disk.all().toString().contains("r1"));
        assertNull(next.core.current());
        // Nobody signs in over it
        assertEquals(503, next.core.claim("<claim>", "mine").get("status"));
        assertTrue(next.wire.sent.isEmpty());

        key.failures = 0;
        Process later = new Process(SealedVaultTest.Disk.of(next.disk.all()));
        assertNull(later.core.current());
        assertEquals("ended", later.core.refresh().get("state"));
        later.answer(200, null);
        later.core.resendSignOuts();
        assertEquals(Arrays.asList("r1"), later.toldTokens());
        assertEquals("[install]", later.names());
    }

    @Test
    public void aSignOutThatCannotBeSealedKeepsTheTokenWhereItLies() {
        app.signIn("a1", "r1", 7);
        key.failures = 1000; // reading goes on from the memory of the process, sealing does not
        assertEquals(map("told", false), app.core.signOut());
        assertEquals(Arrays.asList("r1"), app.toldTokens());
        assertNull(app.core.current());
        assertEquals("[failed_starts, install, session/refresh, signing_out]", app.names());

        key.failures = 0;
        Process next = new Process(SealedVaultTest.Disk.of(app.disk.all()));
        assertNull(next.core.current());
        next.answer(200, null);
        next.core.resendSignOuts();
        assertEquals(Arrays.asList("r1"), next.toldTokens());
        assertEquals("[install]", next.names());
    }

    @Test
    public void aSignOutThatCannotBeSealedButWasHeardLeavesNothing() {
        app.signIn("a1", "r1", 7);
        key.failures = 1000;
        app.answer(200, null);
        assertEquals(map("told", true), app.core.signOut());
        assertEquals("[failed_starts, install]", app.names());
        assertNull(app.core.current());
    }

    /** The one case with nothing left to send: the key is gone for good, and the token with it. The server ends it by its age. */
    @Test
    public void aKeyThatIsGoneTakesTheTokenWithItButNobodyIsSignedIn() {
        app.signIn("a1", "r1", 7);
        Process next = new Process(SealedVaultTest.Disk.of(app.disk.all()));
        key.gone = true;
        next.core.signOut();
        assertTrue(next.wire.sent.isEmpty());
        assertEquals("[]", next.names());
        assertNull(next.core.current());
        next.signIn("b1", "q1", 8);
        assertNotNull(new Process(SealedVaultTest.Disk.of(next.disk.all())).core.current());
    }

    /** The key fails for good, or for the one read of the waiting sign-outs only (3 tries). */
    @Test
    public void earlierSignOutsThatCannotBeReadAreNotOverwritten() {
        for (int failures : new int[] { 1000, 3 }) earlierSignOutsStay(failures);
    }

    private void earlierSignOutsStay(int failures) {
        Process app = new Process(new SealedVaultTest.Disk());
        app.signIn("a1", "r1", 7);
        app.core.signOut();
        app.wire.replies.add(Wire.Reply.NONE); // the first one, still unheard
        app.signIn("b1", "q1", 8);
        Process next = new Process(SealedVaultTest.Disk.of(app.disk.all()));
        assertNotNull(next.core.current()); // the session is in memory, the waiting sign-out is not
        key.failures = failures;
        next.core.signOut();
        key.failures = 0;

        Process later = new Process(SealedVaultTest.Disk.of(next.disk.all()));
        for (int i = 0; i < 4; i++) later.answer(200, null);
        later.core.resendSignOuts();
        assertEquals("[q1, r1]", new TreeSet<>(Arrays.asList(later.toldTokens().toArray(new String[0]))).toString());
        assertEquals("[install]", later.names());
    }

    @Test
    public void theMarkIsNoNameOfThePage() {
        app.signIn("a1", "r1", 7);
        app.core.storeSet("signing_out", "1");
        assertEquals("a1", app.core.current().get("accessToken"));
        assertEquals("1", app.core.storeGet("signing_out"));
    }
}
