package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNotEquals;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

import java.io.File;
import java.nio.file.Files;
import java.util.ArrayDeque;
import java.util.ArrayList;
import java.util.Collections;
import java.util.Deque;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.Future;
import java.util.concurrent.TimeUnit;
import org.junit.Test;

public class SessionCoreTest {

    static final class Sent {

        final String path;
        final Map<String, Object> body;
        final String bearer;

        Sent(String path, Map<String, Object> body, String bearer) {
            this.path = path;
            this.body = body;
            this.bearer = bearer;
        }
    }

    static final class FakeWire implements Wire {

        final List<Sent> sent = Collections.synchronizedList(new ArrayList<>());
        final Deque<Reply> replies = new ArrayDeque<>();
        volatile CountDownLatch hold;
        volatile Runnable beforeAnswer = () -> {};

        @Override
        public Reply post(String path, Map<String, Object> body, String bearer) {
            sent.add(new Sent(path, body, bearer));
            CountDownLatch gate = hold;
            if (gate != null) {
                try {
                    gate.await(5, TimeUnit.SECONDS);
                } catch (InterruptedException e) {
                    Thread.currentThread().interrupt();
                }
            }
            beforeAnswer.run();
            synchronized (replies) {
                return replies.isEmpty() ? Reply.NONE : replies.poll();
            }
        }
    }

    static final class MemoryVault implements Vault {

        final Map<String, String> values = new HashMap<>();
        int writes;
        volatile boolean unreadable;
        volatile Thread askedToLeave; // who wrote the mark of a sign-out down

        @Override
        public synchronized String read(String name) {
            if (unreadable && values.containsKey(name) && !name.equals(SIGNING_OUT)) throw new Unreadable();
            return values.get(name);
        }

        @Override
        public synchronized List<String> names() {
            return new ArrayList<>(values.keySet());
        }

        @Override
        public synchronized void write(Map<String, String> changes) {
            writes++;
            if ("1".equals(changes.get(SIGNING_OUT))) askedToLeave = Thread.currentThread();
            for (Map.Entry<String, String> change : changes.entrySet()) {
                if (change.getValue() == null) values.remove(change.getKey());
                else values.put(change.getKey(), change.getValue());
            }
        }

        @Override
        public boolean writeIfSealed(Map<String, String> changes) {
            write(changes);
            return true;
        }

        @Override
        public void settle() {}

        @Override
        public boolean dropOld() {
            return true;
        }
    }

    private final FakeWire wire = new FakeWire();
    private final MemoryVault vault = new MemoryVault();
    /** How long the core wanted to wait, and what its clock says; no test really waits. */
    private final List<Long> pauses = Collections.synchronizedList(new ArrayList<>());
    private volatile long clock;
    private final SessionCore core = start();

    private SessionCore start() {
        return new SessionCore(wire, vault, "Pixel 8", "1.4.0") {
            void pause(long ms) {
                pauses.add(ms);
            }

            long now() {
                return clock;
            }
        };
    }

    static Map<String, Object> map(Object... pairs) {
        Map<String, Object> map = new HashMap<>();
        for (int i = 0; i < pairs.length; i += 2) map.put((String) pairs[i], pairs[i + 1]);
        return map;
    }

    static Map<String, Object> fixture(String name) throws Exception {
        return frozen("customer/" + name);
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> frozen(String name) throws Exception {
        File dir = new File("").getAbsoluteFile();
        while (!new File(dir, "packages/api-spec/fixtures/customer").isDirectory()) dir = dir.getParentFile();
        byte[] bytes = Files.readAllBytes(new File(dir, "packages/api-spec/fixtures/" + name).toPath());
        return (Map<String, Object>) TestJson.parse(new String(bytes, "UTF-8"));
    }

    /** The server's own name of this device: another one than the install id the app sends in. */
    static final String DEVICE = "0190a3b0-0000-7000-8000-0000000000d1";

    static Map<String, Object> pair(String access, String refresh) {
        return pair(access, refresh, 7);
    }

    static Map<String, Object> pair(String access, String refresh, int person) {
        return map("success", true, "message", "", "data", map("token", access, "token_expires_at", "2027-01-15T10:15:00+00:00", "refresh_token", refresh,
            "user", map("id", person), "device", map("uuid", DEVICE)));
    }

    private void signIn(String access, String refresh) {
        signIn(access, refresh, 7);
    }

    private void signIn(String access, String refresh, int person) {
        wire.replies.add(new Wire.Reply(200, pair(access, refresh, person), null));
        core.verify("+998901234567", "123456");
        wire.sent.clear();
    }

    private String installSent() {
        core.verify("+998901234567", "1");
        Sent sent = wire.sent.remove(wire.sent.size() - 1);
        return (String) ((Map<?, ?>) sent.body.get("device")).get("uuid");
    }

    private static boolean holds(Object value, String text) {
        if (value instanceof Map) {
            for (Map.Entry<?, ?> entry : ((Map<?, ?>) value).entrySet()) if (holds(entry.getKey(), text) || holds(entry.getValue(), text)) return true;
            return false;
        }
        if (value instanceof List) {
            for (Object item : (List<?>) value) if (holds(item, text)) return true;
            return false;
        }
        return value instanceof String && ((String) value).contains(text);
    }

    // --- the refresh token stays here

    @Test
    public void theAnswerOfASignInHasNoRefreshTokenAndTheSessionIsKept() throws Exception {
        for (String name : new String[] { "verify.200.known.json", "verify.200.new.json", "claim.200.mine.json", "claim.200.not_mine.json" }) {
            wire.replies.add(new Wire.Reply(200, fixture(name), null));
            Map<String, Object> answer = name.startsWith("claim") ? core.claim("<claim>", "mine") : core.verify("+998901234567", "123456");
            assertEquals(name, 200, answer.get("status"));
            assertFalse(name, holds(answer, "refresh"));
            assertTrue(name, holds(answer, "<token>"));
            assertTrue(name, holds(answer, "+998901234567"));
            assertEquals("<token>", start().current().get("accessToken"));
            assertEquals("2027-01-15T10:15:00+00:00", start().current().get("accessTokenExpiresAt"));
            assertFalse(holds(core.current(), "refresh"));
        }
    }

    @Test
    public void aRefreshTokenAnywhereInAnAnswerIsRemoved() {
        List<Object> list = new ArrayList<>();
        list.add(map("refresh_token", "secret", "ok", 1));
        wire.replies.add(new Wire.Reply(409, map("message", "m", "data", map("deep", map("refresh_token_expires_at", "x", "list", list))), null));
        Map<String, Object> answer = core.selectAccount("sel", "ref");
        assertFalse(holds(answer, "refresh_token"));
        assertFalse(holds(answer, "secret"));
        assertTrue(holds(answer, "ok"));
        assertNull(core.current());
    }

    @Test
    public void aRefusedRefreshTokenIsNotRepeatedInTheMessageOfTheOutcome() {
        signIn("a1", "r1");
        wire.replies.add(new Wire.Reply(401, map("message", "bad r1", "data", map("reason", "refresh_reused")), null));
        assertFalse(holds(core.refresh(), "r1"));
    }

    // --- what is sent

    @Test
    public void verifySendsTheDeviceAndTheOtherStepsOnlyTheirOwnFields() {
        core.verify("+998901234567", "123456");
        core.selectAccount("sel", "ref");
        core.approval("app");
        core.decline("app");
        core.claim("cl", "not_mine");
        String uuid = (String) ((Map<?, ?>) wire.sent.get(0).body.get("device")).get("uuid");
        assertEquals("/auth/phone/verify", wire.sent.get(0).path);
        assertEquals(
            map("phone", "+998901234567", "code", "123456", "device", map("type", "customer_mobile", "uuid", uuid, "name", "Pixel 8", "platform", "android", "app_version", "1.4.0")),
            wire.sent.get(0).body
        );
        assertEquals("/auth/phone/select-account", wire.sent.get(1).path);
        assertEquals(map("selection_token", "sel", "ref", "ref"), wire.sent.get(1).body);
        assertEquals("/auth/phone/approval", wire.sent.get(2).path);
        assertEquals(map("approval_token", "app"), wire.sent.get(2).body);
        assertEquals("/auth/phone/approval/decline", wire.sent.get(3).path);
        assertEquals("/auth/phone/claim", wire.sent.get(4).path);
        assertEquals(map("claim_token", "cl", "answer", "not_mine"), wire.sent.get(4).body);
        for (Sent sent : wire.sent) assertNull(sent.bearer);
    }

    @Test
    public void aCodeOfTheBotIsSentAsOneAndACodeOfAnSmsSaysNothing() {
        core.verify("+998901234567", "123456", "telegram");
        core.verify("+998901234567", "123456", null);
        assertEquals("telegram", wire.sent.get(0).body.get("channel"));
        assertFalse(wire.sent.get(1).body.containsKey("channel"));
        assertEquals("123456", wire.sent.get(0).body.get("code"));
    }

    /** The bodies both sides agreed on (packages/api-spec/fixtures/customer-requests.json). */
    @Test
    public void everyRequestIsTheFrozenOne() throws Exception {
        Map<String, Object> frozen = frozen("customer-requests.json");
        Map<?, ?> verify = (Map<?, ?>) frozen.get("POST /auth/phone/verify");
        vault.values.put("install", (String) ((Map<?, ?>) verify.get("device")).get("uuid"));
        core.verify("+998901234567", "123456");
        core.selectAccount("<selection-token>", "Zm9vYmFyYmF6cXV4MTIzNA");
        core.approval("<approval-token>");
        core.decline("<approval-token>");
        wire.replies.add(new Wire.Reply(200, fixture("claim.200.mine.json"), null));
        core.claim("<claim-token>", "mine");
        wire.replies.add(new Wire.Reply(503, null, null));
        core.refresh();
        core.signOut();
        int seen = 0;
        for (Sent sent : wire.sent) {
            assertEquals(sent.path, frozen.get("POST " + sent.path), sent.body);
            seen++;
        }
        assertEquals(7, seen);
    }

    @Test
    public void anAnswerSaysWhatThePageMayKnow() {
        wire.replies.add(new Wire.Reply(429, map("message", "Kuting", "data", new ArrayList<>()), "30"));
        assertEquals(map("status", 429, "data", null, "message", "Kuting", "retryAfter", 30), core.verify("+998901234567", "1"));
        wire.replies.add(new Wire.Reply(422, map("data", map("reason", "code")), "30"));
        assertEquals(map("status", 422, "data", map("reason", "code"), "message", "", "retryAfter", null), core.verify("+998901234567", "1"));
        assertEquals(map("status", 0, "data", null, "message", "", "retryAfter", null), core.verify("+998901234567", "1"));
        wire.replies.add(new Wire.Reply(503, null, "Wed, 21 Oct 2026 07:28:00 GMT"));
        assertEquals(map("status", 503, "data", null, "message", "", "retryAfter", null), core.verify("+998901234567", "1"));
    }

    // --- the install

    @Test
    public void theInstallIdOutlivesASignOut() {
        String uuid = installSent();
        signIn("a1", "r1");
        core.signOut();
        assertEquals(uuid, installSent());
        assertTrue(uuid.matches("[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}"));
    }

    @Test
    public void thePageLearnsTheDeviceOfTheSessionAndNeverTheInstallId() {
        String install = installSent();
        assertEquals(map("sessionDevice", null, "platform", "android", "appVersion", "1.4.0"), core.device());
        signIn("a1", "r1");
        assertEquals(map("sessionDevice", DEVICE, "platform", "android", "appVersion", "1.4.0"), start().device());
        assertFalse(holds(core.device(), install));
        wire.replies.add(new Wire.Reply(200, null, null));
        core.signOut();
        assertNull(start().device().get("sessionDevice"));
    }

    // --- refresh

    @Test
    public void refreshSpendsTheStoredTokenAndKeepsTheNewPair() {
        signIn("a1", "r1");
        wire.replies.add(new Wire.Reply(200, pair("a2", "r2"), null));
        Map<String, Object> outcome = core.refresh();
        assertEquals("renewed", outcome.get("state"));
        assertEquals(map("accessToken", "a2", "accessTokenExpiresAt", "2027-01-15T10:15:00+00:00"), outcome.get("session"));
        assertEquals("/auth/refresh", wire.sent.get(0).path);
        // The device the server named in its answer; for the install id it would revoke the whole session
        assertEquals(map("refresh_token", "r1", "device_uuid", DEVICE), wire.sent.get(0).body);
        assertNull(wire.sent.get(0).bearer);

        wire.replies.add(new Wire.Reply(200, pair("a3", "r3"), null));
        start().refresh();
        assertEquals("r2", wire.sent.get(1).body.get("refresh_token"));
    }

    @Test
    public void callersOfARunningRefreshShareItsOutcome() throws Exception {
        signIn("a1", "r1");
        wire.hold = new CountDownLatch(1);
        wire.replies.add(new Wire.Reply(200, pair("a2", "r2"), null));
        ExecutorService pool = Executors.newFixedThreadPool(4);
        List<Future<Map<String, Object>>> outcomes = new ArrayList<>();
        for (int i = 0; i < 4; i++) outcomes.add(pool.submit(core::refresh));
        while (wire.sent.isEmpty()) Thread.sleep(5);
        Thread.sleep(100);
        wire.hold.countDown();
        for (Future<Map<String, Object>> outcome : outcomes) assertEquals("renewed", outcome.get(5, TimeUnit.SECONDS).get("state"));
        pool.shutdown();
        assertEquals(1, wire.sent.size());
    }

    @Test
    public void aRefusedRefreshEndsTheSessionButKeepsWhatThePageStored() {
        signIn("a1", "r1");
        core.storeSet("checkout-attempt:7", "open");
        wire.replies.add(new Wire.Reply(401, map("message", "m", "data", map("reason", "refresh_expired")), null));
        assertEquals(map("state", "ended", "reason", "refresh_expired"), core.refresh());
        assertNull(core.current());
        assertFalse(vault.values.toString(), vault.values.containsValue("r1") || vault.values.containsValue("a1"));
        assertEquals("open", core.storeGet("checkout-attempt:7"));
        assertEquals(map("state", "ended", "reason", null), core.refresh());
        assertEquals(1, wire.sent.size());

        signIn("a2", "r2"); // the same person again
        assertEquals("open", core.storeGet("checkout-attempt:7"));
    }

    @Test
    public void whatThePageStoredIsGoneWhenAnotherPersonSignsIn() {
        signIn("a1", "r1", 7);
        core.storeSet("checkout-attempt:7", "open");
        wire.replies.add(new Wire.Reply(401, map("data", map("reason", "refresh_expired")), null));
        core.refresh();
        signIn("b1", "q1", 8);
        assertNull(core.storeGet("checkout-attempt:7"));
        core.storeSet("person", "Lola");
        signIn("c1", "p1", 7);
        assertNull(core.storeGet("person"));
        assertEquals("c1", core.current().get("accessToken"));
    }

    // The server keeps a spent refresh token usable for days, for this one case: its answer got lost on the way
    @Test
    public void aLostAnswerIsAskedForAgainAtOnceWithTheSameToken() {
        for (Wire.Reply lost : new Wire.Reply[] { Wire.Reply.NONE, new Wire.Reply(502, null, null), new Wire.Reply(504, null, null), new Wire.Reply(200, null, null) }) {
            signIn("a1", "r1");
            pauses.clear();
            wire.replies.add(lost);
            wire.replies.add(new Wire.Reply(200, pair("a2", "r2"), null));
            assertEquals("renewed", core.refresh().get("state"));
            assertEquals(2, wire.sent.size());
            assertEquals(wire.sent.get(0).body, wire.sent.get(1).body);
            assertTrue(pauses.isEmpty());
        }
    }

    @Test
    public void afterThreeLostAnswersTheSessionStaysAndTheOutcomeIsUnavailable() {
        signIn("a1", "r1");
        assertEquals(map("state", "unavailable", "status", 0), core.refresh());
        assertEquals(3, wire.sent.size());
        assertEquals(Collections.singletonList(1_000L), pauses);
        assertEquals("a1", core.current().get("accessToken"));
        assertEquals("r1", vault.read("session/refresh"));
    }

    @Test
    public void aSlowLossIsNotRepeatedPastTheTimeTheServerForgivesIt() {
        signIn("a1", "r1");
        wire.beforeAnswer = () -> clock += 12_000;
        assertEquals(map("state", "unavailable", "status", 0), core.refresh());
        assertEquals(2, wire.sent.size());
    }

    @Test
    public void aRefusalOrABusyServerIsNotAskedTwice() {
        for (int status : new int[] { 422, 429, 503 }) {
            signIn("a1", "r1");
            wire.replies.add(new Wire.Reply(status, null, null));
            assertEquals(map("state", "unavailable", "status", status), core.refresh());
            assertEquals(1, wire.sent.size());
        }
    }

    @Test
    public void aSignOutDoesNotWaitForTheRepeats() throws Exception {
        signIn("a1", "r1");
        wire.hold = new CountDownLatch(1);
        ExecutorService pool = Executors.newFixedThreadPool(2);
        Future<Map<String, Object>> refresh = pool.submit(core::refresh);
        while (wire.sent.isEmpty()) Thread.sleep(5);
        Future<Map<String, Object>> out = pool.submit(core::signOut);
        Thread.sleep(100);
        wire.hold.countDown();
        assertEquals("unavailable", refresh.get(5, TimeUnit.SECONDS).get("state"));
        out.get(5, TimeUnit.SECONDS);
        pool.shutdown();
        assertEquals("/auth/logout", wire.sent.get(1).path);
        assertNull(core.current());
    }

    @Test
    public void a401WithoutTheServersReasonIsNotTheEndOfTheSession() throws Exception {
        signIn("a1", "r1");
        for (Map<String, Object> body : java.util.Arrays.asList(null, map("message", "Login to the network"), map("data", map("reason", 7)), fixture("error.401.json"))) {
            wire.replies.add(new Wire.Reply(401, body, null));
            assertEquals(map("state", "unavailable", "status", 401), core.refresh());
            assertEquals("a1", core.current().get("accessToken"));
            assertEquals("r1", vault.read("session/refresh"));
        }
    }

    /** Nobody comes back to an erased account: the checkout attempt kept for it has the phone and the address. */
    @Test
    public void anErasedAccountLeavesNothingOfThePerson() throws Exception {
        signIn("a1", "r1");
        core.storeSet("checkout-attempt:7", "phone and address");
        wire.replies.add(new Wire.Reply(401, fixture("write.401.account_erased.json"), null));
        assertEquals(map("state", "ended", "reason", "account_erased"), core.refresh());
        assertEquals("[install]", vault.names().toString());
    }

    @Test
    public void aBlockedAccountEndsTheSessionButABare403DoesNot() {
        signIn("a1", "r1");
        wire.replies.add(new Wire.Reply(403, null, null));
        assertEquals(map("state", "unavailable", "status", 403), core.refresh());
        wire.replies.add(new Wire.Reply(403, map("data", map("reason", "account_blocked")), null));
        assertEquals(map("state", "ended", "reason", "account_blocked"), core.refresh());
    }

    @Test
    public void noAnswerAndAnUnwellServerLeaveTheSession() {
        signIn("a1", "r1");
        for (int status : new int[] { 0, 429, 500, 503, 200 }) {
            wire.replies.add(new Wire.Reply(status, null, null));
            assertEquals(map("state", "unavailable", "status", status), core.refresh());
            assertEquals("a1", core.current().get("accessToken"));
        }
    }

    // --- a phone that cannot open its store now

    @Test
    public void whatCannotBeReadNowIsNotTakenForMissing() {
        String install = installSent();
        signIn("a1", "r1");
        vault.unreadable = true;
        assertEquals(map("state", "unavailable", "status", 0), core.refresh());
        assertEquals(503, core.verify("+998901234567", "123456").get("status"));
        boolean said = false;
        try {
            core.current();
        } catch (Vault.Unreadable e) {
            said = true;
        }
        assertTrue("the page must not hear 'signed out'", said);
        assertNull(core.device().get("sessionDevice"));
        core.resendSignOuts();
        assertTrue(wire.sent.isEmpty());
        vault.unreadable = false;
        assertEquals("a1", core.current().get("accessToken"));
        assertEquals(install, installSent());
    }

    @Test
    public void signingOutWorksWithoutReading() {
        signIn("a1", "r1");
        core.storeSet("person", "Aziz");
        vault.unreadable = true;
        assertEquals(map("told", false), core.signOut());
        vault.unreadable = false;
        assertNull(core.current());
        assertNull(core.storeGet("person"));
    }

    // --- sign-out

    @Test
    public void signOutAlwaysSendsTheRefreshTokenAndWipesWhateverTheServerSays() throws Exception {
        for (int status : new int[] { 200, 401 }) {
            signIn("a1", "r1");
            core.storeSet("person", "Aziz");
            // The 401 is the server's own: it says so
            wire.replies.add(new Wire.Reply(status, status == 401 ? fixture("error.401.json") : null, null));
            assertEquals(map("told", true), core.signOut());
            assertEquals("/auth/logout", wire.sent.get(0).path);
            assertEquals(map("refresh_token", "r1"), wire.sent.get(0).body);
            assertEquals("a1", wire.sent.get(0).bearer);
            assertNull(core.current());
            assertNull(core.storeGet("person"));
            wire.sent.clear();
            core.resendSignOuts();
            assertTrue(wire.sent.isEmpty());
        }
        assertEquals(map("told", true), core.signOut());
        assertTrue(wire.sent.isEmpty());
    }

    /** A captive portal, a proxy, a server in trouble: the server may know nothing of the sign-out. */
    @Test
    public void onlyTheServersOwnWordCountsAsHeard() {
        Map<String, Object> strange = map("message", "Login to the network");
        Wire.Reply[] unheard = {
            new Wire.Reply(401, null, null), new Wire.Reply(401, strange, null), new Wire.Reply(403, strange, null), new Wire.Reply(404, null, null), new Wire.Reply(302, null, null),
            new Wire.Reply(204, null, null), new Wire.Reply(422, null, null), new Wire.Reply(429, null, null), new Wire.Reply(503, null, null),
        };
        for (Wire.Reply reply : unheard) {
            signIn("a1", "r1");
            wire.replies.add(reply);
            assertEquals("" + reply.status, map("told", false), core.signOut());
            wire.replies.add(reply);
            core.resendSignOuts();
            assertEquals("r1", vault.read("unheard_sign_outs"));
            wire.replies.add(new Wire.Reply(401, map("data", map("reason", "refresh_invalid")), null));
            core.resendSignOuts();
            assertNull(vault.read("unheard_sign_outs"));
        }
    }

    @Test
    public void aSignOutNobodyHeardIsSentAgainAtTheNextStart() {
        signIn("a1", "r1");
        assertEquals(map("told", false), core.signOut());
        assertNull(core.current());

        SessionCore next = start();
        assertNull(next.current());
        wire.sent.clear();
        next.resendSignOuts(); // still no answer
        wire.replies.add(new Wire.Reply(200, null, null));
        start().resendSignOuts();
        assertEquals(2, wire.sent.size());
        for (Sent sent : wire.sent) {
            assertEquals("/auth/logout", sent.path);
            assertEquals(map("refresh_token", "r1"), sent.body);
            assertNull(sent.bearer);
        }
        start().resendSignOuts();
        assertEquals(2, wire.sent.size());
    }

    @Test
    public void theUnheardSignOutIsNeverUsedAsASession() {
        signIn("a1", "r1");
        core.signOut();
        wire.sent.clear();
        assertEquals(map("state", "ended", "reason", null), core.refresh());
        assertTrue(wire.sent.isEmpty());
        wire.replies.add(Wire.Reply.NONE); // the sign-out, still unheard
        signIn("b1", "q1");
        wire.replies.add(new Wire.Reply(200, null, null));
        core.resendSignOuts();
        assertEquals("b1", core.current().get("accessToken"));
    }

    @Test
    public void anUnheardSignOutGoesBeforeTheNextSignInStep() {
        signIn("a1", "r1");
        core.signOut();
        wire.sent.clear();
        wire.replies.add(new Wire.Reply(200, null, null));
        wire.replies.add(new Wire.Reply(200, pair("b1", "q1"), null));
        assertEquals(200, core.verify("+998901234567", "123456").get("status"));
        assertEquals("/auth/logout", wire.sent.get(0).path);
        assertEquals("/auth/phone/verify", wire.sent.get(1).path);
        core.approval("app");
        assertEquals(3, wire.sent.size());
        assertEquals("b1", core.current().get("accessToken"));
    }

    @Test
    public void whileNobodyAnswersOnlyOneUnheardSignOutIsTried() {
        for (String token : new String[] { "r1", "r2" }) {
            wire.replies.add(Wire.Reply.NONE);
            signInQuietly(token);
            core.signOut();
        }
        wire.sent.clear();
        core.resendSignOuts();
        assertEquals(1, wire.sent.size());
        assertEquals("r1", wire.sent.get(0).body.get("refresh_token"));
    }

    private void signInQuietly(String refresh) {
        boolean waiting = vault.read("unheard_sign_outs") != null;
        if (!waiting) wire.replies.clear();
        wire.replies.add(new Wire.Reply(200, pair("a", refresh), null));
        core.verify("+998901234567", "123456");
    }

    @Test
    public void twoResendsAtOnceSendEachSignOutOnce() throws Exception {
        signIn("a1", "r1");
        core.signOut();
        wire.sent.clear();
        wire.hold = new CountDownLatch(1);
        wire.replies.add(new Wire.Reply(200, null, null));
        ExecutorService pool = Executors.newFixedThreadPool(2);
        Future<?> first = pool.submit(core::resendSignOuts);
        while (wire.sent.isEmpty()) Thread.sleep(5);
        pool.submit(core::resendSignOuts).get(5, TimeUnit.SECONDS);
        wire.hold.countDown();
        first.get(5, TimeUnit.SECONDS);
        pool.shutdown();
        assertEquals(1, wire.sent.size());
    }

    @Test
    public void signOutDuringARefreshSendsTheNewToken() throws Exception {
        signIn("a1", "r1");
        wire.hold = new CountDownLatch(1);
        wire.replies.add(new Wire.Reply(200, pair("a2", "r2"), null));
        wire.replies.add(new Wire.Reply(200, null, null));
        ExecutorService pool = Executors.newFixedThreadPool(2);
        Future<Map<String, Object>> refresh = pool.submit(core::refresh);
        while (wire.sent.isEmpty()) Thread.sleep(5);
        Future<Map<String, Object>> out = pool.submit(core::signOut);
        Thread.sleep(50);
        wire.hold.countDown();
        assertEquals("ended", refresh.get(5, TimeUnit.SECONDS).get("state"));
        assertEquals(map("told", true), out.get(5, TimeUnit.SECONDS));
        pool.shutdown();
        assertEquals("r2", wire.sent.get(1).body.get("refresh_token"));
        assertNull(core.current());
    }

    // --- the store

    @Test
    public void theStoreTakesItsOwnKeysOnly() {
        core.storeSet("checkout:v1", "x");
        assertEquals("x", start().storeGet("checkout:v1"));
        core.storeRemove("checkout:v1");
        assertNull(core.storeGet("checkout:v1"));
        for (String key : new String[] { "", "A", "s/refresh", "a b", new String(new char[65]).replace('\0', 'a') }) {
            boolean refused = false;
            try {
                core.storeSet(key, "x");
            } catch (IllegalArgumentException e) {
                refused = true;
            }
            assertTrue("key '" + key + "'", refused);
        }
        boolean refused = false;
        try {
            core.storeSet("big", new String(new char[64 * 1024 + 1]).replace('\0', 'a'));
        } catch (IllegalArgumentException e) {
            refused = true;
        }
        assertTrue(refused);
    }

    @Test
    public void theStoreHasRoomForSoManyKeysAndNoMore() {
        for (int i = 0; i < 32; i++) core.storeSet("k" + i, "x");
        core.storeSet("k0", "y"); // one that is there may change
        boolean refused = false;
        try {
            core.storeSet("one-more", "x");
        } catch (IllegalArgumentException e) {
            refused = true;
        }
        assertTrue(refused);
        core.storeRemove("k1");
        core.storeSet("one-more", "x");
        assertEquals("x", core.storeGet("one-more"));
    }

    @Test
    public void theStoreCannotReachTheTokens() {
        signIn("a1", "r1");
        for (String name : vault.names()) {
            if (!name.matches("[a-z0-9_.:-]{1,64}")) continue;
            assertNotEquals("r1", core.storeGet(name));
            assertNull(core.storeGet(name));
        }
    }

    @Test
    public void thePairIsWrittenInOneStep() {
        int before = vault.writes;
        signIn("a1", "r1");
        // the install id and the pair: nothing between the two halves of the pair where the process could die
        assertEquals(before + 2, vault.writes);
    }
}
