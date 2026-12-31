package uz.rizqim.app.session;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.HashMap;
import java.util.HashSet;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.UUID;
import java.util.concurrent.ExecutionException;
import java.util.concurrent.FutureTask;
import java.util.concurrent.locks.ReentrantLock;
import java.util.function.Supplier;
import java.util.regex.Pattern;

/**
 * The session of the app (customer/miniapp/src/platform/app/session/SessionBridge.ts is the agreement with the page). The
 * rule it exists for: the refresh token never leaves this class except to the server. Methods block; the plugin calls them
 * off the main thread. Nothing here is ever logged.
 */
class SessionCore {

    private static final Set<String> NATIVE_ONLY = new HashSet<>(Arrays.asList("refresh_token", "refresh_token_expires_at"));
    private static final Pattern STORE_KEY = Pattern.compile("[a-z0-9_.:-]{1,64}");
    private static final int LARGEST_VALUE = 64 * 1024;
    private static final int MOST_KEYS = 32;
    private static final int MOST_UNHEARD = 5;

    // For an answer that got lost on the way the server takes a spent refresh token again: from a phone app for days
    // (auth.tokens.refresh_repeat_days, docs/AUTH.md 2), as long as nothing of the pair it issued was ever used. So these
    // limits are not the server's: they are how long one call goes on by itself. The token stays, the next call repeats.
    private static final long[] REPEAT_AFTER_MS = { 0, 1_000 };
    private static final long REPEAT_WITHIN_MS = 15_000;

    /** The message of the server's 401 (packages/api-spec/fixtures/customer/error.401.json). */
    private static final String UNAUTHENTICATED = "Unauthenticated.";

    // Names in the vault. '/' is not allowed in a store key, so the page's keys can never name one that is not its own.
    private static final String ACCESS = "session/access";
    private static final String ACCESS_EXPIRES = "session/access_expires";
    private static final String REFRESH = "session/refresh";
    /** The server's own id of this device, from its answer. Not INSTALL, which only signs the phone in. */
    private static final String DEVICE = "session/device";
    /** Whose page/* values there are; outlives a session the server ended. */
    private static final String ACCOUNT = "account";
    private static final String UNHEARD = "unheard_sign_outs";
    private static final String INSTALL = "install";
    private static final String PAGE = "page/";

    private final Wire wire;
    private final Vault vault;
    private final String deviceName;
    private final String appVersion;

    /** Held by everything that changes the session, for as long as its request runs. */
    private final ReentrantLock changing = new ReentrantLock(true);
    private final ReentrantLock resending = new ReentrantLock();
    private FutureTask<Map<String, Object>> refreshing;

    SessionCore(Wire wire, Vault vault, String deviceName, String appVersion) {
        this.wire = wire;
        this.vault = vault;
        this.deviceName = deviceName;
        this.appVersion = appVersion;
    }

    // --- the sign-in steps

    Map<String, Object> verify(String phone, String code) {
        return verify(phone, code, null);
    }

    /** `channel`: "telegram" for a code the bot sent; null for one from an SMS, and then nothing is said of it. */
    Map<String, Object> verify(String phone, String code, String channel) {
        String install;
        try {
            install = install();
        } catch (Vault.Unreadable e) {
            return notNow(); // a new id would be another phone
        }
        Map<String, Object> body = map("phone", phone, "code", code, "device",
            map("type", "customer_mobile", "uuid", install, "name", deviceName, "platform", "android", "app_version", appVersion));
        if (channel != null) body.put("channel", channel);
        return step("/auth/phone/verify", body);
    }

    Map<String, Object> selectAccount(String selectionToken, String ref) {
        return step("/auth/phone/select-account", map("selection_token", selectionToken, "ref", ref));
    }

    Map<String, Object> approval(String approvalToken) {
        return step("/auth/phone/approval", map("approval_token", approvalToken));
    }

    Map<String, Object> decline(String approvalToken) {
        return step("/auth/phone/approval/decline", map("approval_token", approvalToken));
    }

    Map<String, Object> claim(String claimToken, String answer) {
        return step("/auth/phone/claim", map("claim_token", claimToken, "answer", answer));
    }

    private Map<String, Object> step(String path, Map<String, Object> body) {
        resendSignOuts();
        changing.lock();
        try {
            // A sign-out the phone could not finish: the next session would take the place of the token it still has to send
            if (leaving()) finishSignOut();
            if (leaving()) return notNow();
            Wire.Reply reply = wire.post(path, body, null);
            if (reply.status == 200 && hasPair(reply) && !signIn(reply)) {
                // Nobody will have this session: the page must not hear of it, and the server can end it
                Map<String, String> pair = pairOf(reply);
                wire.post("/auth/logout", map("refresh_token", pair.get(REFRESH)), pair.get(ACCESS));
                return notNow();
            }
            return map("status", reply.status, "data", withoutNativeFields(dataOf(reply)), "message", messageOf(reply), "retryAfter", retryAfterOf(reply));
        } finally {
            changing.unlock();
        }
    }

    private static Map<String, Object> notNow() {
        return map("status", 503, "data", null, "message", "", "retryAfter", null);
    }

    // --- the session

    /** What the page may know of the stored session; null: signed out. {@link Vault.Unreadable}: nobody can say now. */
    Map<String, Object> current() {
        if (leaving()) return null;
        String access = vault.read(ACCESS);
        if (access == null || vault.read(REFRESH) == null) return null;
        String expires = vault.read(ACCESS_EXPIRES);
        return map("accessToken", access, "accessTokenExpiresAt", expires == null ? "" : expires);
    }

    /** One at a time: a call made while one runs gets the same outcome (a refresh token sent twice ends the session). */
    Map<String, Object> refresh() {
        FutureTask<Map<String, Object>> task;
        boolean mine = false;
        synchronized (this) {
            if (refreshing == null) {
                refreshing = new FutureTask<>(this::spendRefreshToken);
                mine = true;
            }
            task = refreshing;
        }
        if (mine) {
            task.run();
            synchronized (this) {
                refreshing = null;
            }
        }
        boolean interrupted = false;
        try {
            while (true) {
                try {
                    return task.get();
                } catch (InterruptedException e) {
                    interrupted = true;
                } catch (ExecutionException e) {
                    return map("state", "unavailable", "status", 0);
                }
            }
        } finally {
            if (interrupted) Thread.currentThread().interrupt();
        }
    }

    private Map<String, Object> spendRefreshToken() {
        changing.lock();
        try {
            if (leaving()) return map("state", "ended", "reason", null);
            String refresh = vault.read(REFRESH);
            String device = vault.read(DEVICE);
            if (refresh == null || device == null) {
                forgetSession();
                return map("state", "ended", "reason", null);
            }
            Map<String, Object> body = map("refresh_token", refresh, "device_uuid", device);
            Wire.Reply reply = postUntilHeard(body);
            if (reply.status == 200 && hasPair(reply)) {
                // Written also when the person signed out meanwhile: then it is the pair to revoke, and nobody's session
                vault.write(pairOf(reply));
                Map<String, Object> session = current();
                return session == null ? map("state", "ended", "reason", null) : map("state", "renewed", "session", session);
            }
            // Only the server's own refusal, which always says why, ends a session: a bare 401 or 403 can be anybody's on the way
            String reason = reasonOf(reply);
            if ((reply.status == 401 || reply.status == 403) && reason != null) {
                if (reason.equals("account_erased")) wipe();
                else forgetSession();
                return map("state", "ended", "reason", reason);
            }
            return map("state", "unavailable", "status", reply.status);
        } catch (Vault.Unreadable e) {
            return map("state", "unavailable", "status", 0);
        } finally {
            changing.unlock();
        }
    }

    /** A lost answer may have carried the only new pair: it is asked for again at once, while the server still gives it. */
    private Wire.Reply postUntilHeard(Map<String, Object> body) {
        long begun = now();
        Wire.Reply reply = wire.post("/auth/refresh", body, null);
        int status = reply.status;
        for (long after : REPEAT_AFTER_MS) {
            // Somebody waiting (a sign-out) needs no new pair
            if (!isLost(reply) || changing.hasQueuedThreads() || leaving()) break;
            if (after > 0) pause(after);
            if (now() - begun > REPEAT_WITHIN_MS) break;
            reply = wire.post("/auth/refresh", body, null);
            if (reply.status != 0) status = reply.status;
        }
        return reply.status == 0 && status != 0 ? new Wire.Reply(status, null, null) : reply;
    }

    private static boolean isLost(Wire.Reply reply) {
        return reply.status == 0 || reply.status == 500 || reply.status == 502 || reply.status == 504 || (reply.status == 200 && !hasPair(reply));
    }

    void pause(long ms) {
        try {
            Thread.sleep(ms);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
        }
    }

    long now() {
        return System.nanoTime() / 1_000_000;
    }

    Map<String, Object> signOut() {
        return askToLeave().get();
    }

    /**
     * WHO LEAVES IS WHOEVER IS SIGNED IN AT THIS MOMENT. With nobody signed in there is no mark, and a sign-in step that
     * waits for the server right now goes on undisturbed; with somebody, a step that brings the next person's session puts
     * the leaving token aside ({@link #signIn}).
     * The mark goes to the disk before anything is waited for: a request that hangs holds the lock for as long as it hangs
     * ({@link HttpWire}), and whenever the process dies from here on, the next start finds the person signed out and
     * finishes the rest ({@link #resendSignOuts}).
     * Quick; what it returns waits for the lock and the server, and gives the answer.
     */
    Supplier<Map<String, Object>> askToLeave() {
        boolean somebody;
        synchronized (vault) { // no session comes or goes between the look and the mark
            somebody = vault.names().contains(REFRESH);
            Map<String, String> mark = ofThePerson();
            if (somebody) mark.put(Vault.SIGNING_OUT, "1");
            vault.write(mark);
        }
        boolean held = vault.dropOld();
        return () -> {
            boolean told = somebody ? leave() : !hasUnheard();
            // The disk may have room by now
            return !somebody || held || vault.dropOld() ? map("told", told) : map("told", told, "held", false);
        };
    }

    /** Whether the server heard of it. */
    private boolean leave() {
        changing.lock();
        try {
            if (leaving()) return finishSignOut();
        } finally {
            changing.unlock();
        }
        // Somebody else has finished it, or a sign-in has left the token to be sent: whoever is signed in now is not the one who left
        if (hasUnheard()) resendSignOuts();
        return !hasUnheard();
    }

    /** Somebody signed out, and that is not finished. */
    private boolean leaving() {
        return vault.read(Vault.SIGNING_OUT) != null;
    }

    /** Under the lock. Whether the server heard of it; the mark stays only while the token cannot be read or put aside. */
    private boolean finishSignOut() {
        String refresh;
        String access = null;
        try {
            refresh = vault.read(REFRESH);
        } catch (Vault.Unreadable e) {
            keepOnlyTheToken();
            return false;
        }
        if (refresh == null) {
            wipe();
            return !hasUnheard();
        }
        try {
            access = vault.read(ACCESS);
        } catch (Vault.Unreadable e) {
            // the refresh token alone will do
        }
        boolean aside = putAside(refresh);
        if (!aside) keepOnlyTheToken();
        boolean told = heard(wire.post("/auth/logout", map("refresh_token", refresh), access));
        if (told && aside) forgetUnheard(refresh);
        else if (told) wipe();
        return told;
    }

    /** The sign-outs the server never heard of: when the app comes to the front, and before every step of a sign-in. */
    void resendSignOuts() {
        vault.settle();
        if (!resending.tryLock()) return;
        try {
            if (leaving()) {
                changing.lock();
                try {
                    if (leaving() && !finishSignOut()) return;
                } finally {
                    changing.unlock();
                }
            }
            for (String refresh : unheard()) {
                if (!heard(wire.post("/auth/logout", map("refresh_token", refresh), null))) return;
                changing.lock();
                try {
                    forgetUnheard(refresh);
                } finally {
                    changing.unlock();
                }
            }
        } catch (Vault.Unreadable e) {
            // next time
        } finally {
            resending.unlock();
        }
    }

    /** 200, or the server's own 401: it knows of no such session. Anything else may never have reached the server. */
    private static boolean heard(Wire.Reply reply) {
        return reply.status == 200 || (reply.status == 401 && (reasonOf(reply) != null || messageOf(reply).equals(UNAUTHENTICATED)));
    }

    // --- the device and the page's own small values

    /** `sessionDevice`: this phone as the server names it in this session; the install id is nobody's business. */
    Map<String, Object> device() {
        String device;
        try {
            device = leaving() ? null : vault.read(DEVICE);
        } catch (Vault.Unreadable e) {
            device = null;
        }
        return map("sessionDevice", device, "platform", "android", "appVersion", appVersion);
    }

    String storeGet(String key) {
        return vault.read(storeName(key));
    }

    synchronized void storeSet(String key, String value) {
        String name = storeName(key);
        if (value.getBytes(java.nio.charset.StandardCharsets.UTF_8).length > LARGEST_VALUE) throw new IllegalArgumentException("value too large");
        int others = 0;
        for (String there : vault.names()) if (there.startsWith(PAGE) && !there.equals(name)) others++;
        if (others >= MOST_KEYS) throw new IllegalArgumentException("too many keys");
        vault.write(Collections.singletonMap(name, value));
    }

    void storeRemove(String key) {
        vault.write(Collections.singletonMap(storeName(key), null));
    }

    private static String storeName(String key) {
        if (key == null || !STORE_KEY.matcher(key).matches()) throw new IllegalArgumentException("bad key");
        return PAGE + key;
    }

    // --- inside

    private synchronized String install() {
        String uuid = vault.read(INSTALL);
        if (uuid == null) {
            uuid = UUID.randomUUID().toString();
            vault.write(Collections.singletonMap(INSTALL, uuid));
        }
        return uuid;
    }

    private static boolean hasPair(Wire.Reply reply) {
        Map<String, Object> data = dataOf(reply);
        return data != null && data.get("token") instanceof String && data.get("refresh_token") instanceof String;
    }

    /** The session of an answer that has one: always written in one step. */
    private static Map<String, String> pairOf(Wire.Reply reply) {
        Map<String, Object> data = dataOf(reply);
        Object expires = data.get("token_expires_at");
        Map<String, String> pair = new HashMap<>();
        pair.put(ACCESS, (String) data.get("token"));
        pair.put(ACCESS_EXPIRES, expires instanceof String ? (String) expires : "");
        pair.put(REFRESH, (String) data.get("refresh_token"));
        Object device = data.get("device") instanceof Map ? ((Map<?, ?>) data.get("device")).get("uuid") : null;
        if (device instanceof String) pair.put(DEVICE, (String) device);
        return pair;
    }

    /**
     * false: somebody asked to leave while the server was answering, and the phone can put their token nowhere now. Then
     * nothing has changed. Otherwise they leave, whoever has just signed in stays, and both are written in one step.
     */
    private boolean signIn(Wire.Reply reply) {
        Object user = dataOf(reply).get("user");
        Object id = user instanceof Map ? ((Map<?, ?>) user).get("id") : null;
        String account = id == null ? null : String.valueOf(id);
        synchronized (vault) {
            String before;
            try {
                before = vault.read(ACCOUNT);
            } catch (Vault.Unreadable e) {
                before = null;
            }
            Map<String, String> changes = namesFrom("session/");
            // What the page stored for the person before stays only when it is proven to be the same one
            if (account == null || !account.equals(before)) changes.putAll(namesFrom(PAGE));
            changes.put(ACCOUNT, account);
            changes.putAll(pairOf(reply));
            if (!leaving()) {
                vault.write(changes);
                return true;
            }
            changes.put(Vault.SIGNING_OUT, null);
            try {
                String refresh = vault.read(REFRESH);
                if (refresh != null) changes.put(UNHEARD, unheardWith(refresh));
            } catch (Vault.Unreadable e) {
                return false;
            }
            return vault.writeIfSealed(changes);
        }
    }

    /** The server ended it. What the page stored stays for the same person's next sign-in. */
    private void forgetSession() {
        vault.write(namesFrom("session/"));
    }

    private Map<String, String> namesFrom(String start) {
        Map<String, String> gone = new HashMap<>();
        for (String name : vault.names()) if (name.startsWith(start)) gone.put(name, null);
        return gone;
    }

    /** What the phone keeps of the person beside the session. */
    private Map<String, String> ofThePerson() {
        Map<String, String> gone = namesFrom(PAGE);
        gone.put(ACCOUNT, null);
        return gone;
    }

    private Map<String, String> everything() {
        Map<String, String> gone = ofThePerson();
        gone.putAll(namesFrom("session/"));
        gone.put(Vault.SIGNING_OUT, null);
        return gone;
    }

    private void wipe() {
        vault.write(everything());
    }

    /** Behind the mark, sealed as it lies: sent when the phone can read it again. */
    private void keepOnlyTheToken() {
        Map<String, String> gone = everything();
        gone.remove(REFRESH);
        gone.remove(Vault.SIGNING_OUT);
        vault.write(gone);
    }

    /** Wipes everything and puts the token among the unheard sign-outs, in one step; false: the phone cannot do that now. */
    private boolean putAside(String refresh) {
        Map<String, String> changes = everything();
        try {
            changes.put(UNHEARD, unheardWith(refresh));
        } catch (Vault.Unreadable e) {
            return false;
        }
        return vault.writeIfSealed(changes);
    }

    private String unheardWith(String refresh) {
        List<String> waiting = unheard();
        waiting.add(refresh);
        while (waiting.size() > MOST_UNHEARD) waiting.remove(0);
        return String.join("\n", waiting);
    }

    private boolean hasUnheard() {
        try {
            return !unheard().isEmpty();
        } catch (Vault.Unreadable e) {
            return true;
        }
    }

    private List<String> unheard() {
        String waiting = vault.read(UNHEARD);
        return waiting == null || waiting.isEmpty() ? new ArrayList<>() : new ArrayList<>(Arrays.asList(waiting.split("\n")));
    }

    private void forgetUnheard(String refresh) {
        List<String> waiting = unheard();
        waiting.remove(refresh);
        vault.write(Collections.singletonMap(UNHEARD, waiting.isEmpty() ? null : String.join("\n", waiting)));
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> dataOf(Wire.Reply reply) {
        Object data = reply.body == null ? null : reply.body.get("data");
        return data instanceof Map ? (Map<String, Object>) data : null;
    }

    /** The server's word for why it refused; null: it gave none, or the answer is not the server's. */
    private static String reasonOf(Wire.Reply reply) {
        Map<String, Object> data = dataOf(reply);
        Object reason = data == null ? null : data.get("reason");
        return reason instanceof String ? (String) reason : null;
    }

    private static String messageOf(Wire.Reply reply) {
        Object message = reply.body == null ? null : reply.body.get("message");
        return message instanceof String ? (String) message : "";
    }

    private static Integer retryAfterOf(Wire.Reply reply) {
        if ((reply.status != 429 && reply.status != 503) || reply.retryAfter == null) return null;
        try {
            return Math.max(0, Integer.parseInt(reply.retryAfter.trim()));
        } catch (NumberFormatException e) {
            return null; // the date form: the page falls back to its own wait
        }
    }

    private static Object withoutNativeFields(Object value) {
        if (value instanceof Map) {
            Map<String, Object> copy = new HashMap<>();
            for (Map.Entry<?, ?> entry : ((Map<?, ?>) value).entrySet()) {
                String name = String.valueOf(entry.getKey());
                if (!NATIVE_ONLY.contains(name)) copy.put(name, withoutNativeFields(entry.getValue()));
            }
            return copy;
        }
        if (value instanceof List) {
            List<Object> copy = new ArrayList<>();
            for (Object item : (List<?>) value) copy.add(withoutNativeFields(item));
            return copy;
        }
        return value;
    }

    private static Map<String, Object> map(Object... pairs) {
        Map<String, Object> map = new HashMap<>();
        for (int i = 0; i < pairs.length; i += 2) map.put((String) pairs[i], pairs[i + 1]);
        return map;
    }
}
