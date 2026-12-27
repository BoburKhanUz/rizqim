package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;
import static uz.rizqim.app.session.SessionCoreTest.fixture;
import static uz.rizqim.app.session.SessionCoreTest.map;

import com.getcapacitor.JSObject;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import java.io.File;
import java.lang.reflect.Method;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Map;
import java.util.TreeSet;
import java.util.concurrent.BlockingQueue;
import java.util.concurrent.LinkedBlockingQueue;
import java.util.concurrent.TimeUnit;
import org.junit.Test;

/** THE REFRESH TOKEN NEVER REACHES JAVASCRIPT: the plugin as Capacitor calls it, and every word it gives back to the page. */
public class SessionPluginTest {

    private static final String SECRET = "refresh-must-stay-native";

    /** Capacitor's own call object; what would go over the bridge is kept as text instead. */
    private static final class Call extends PluginCall {

        final Map<String, Object> options;
        final BlockingQueue<String> answer = new LinkedBlockingQueue<>();

        Call(String method, Map<String, Object> options) {
            super(null, "RizqimSession", "1", method, null);
            this.options = options;
        }

        // Android's org.json, which holds the options in the app, is only a stub on the JVM
        @Override
        public String getString(String name, String otherwise) {
            return (String) options.getOrDefault(name, otherwise);
        }

        @Override
        public void resolve(JSObject data) {
            answer.add(String.valueOf(data));
        }

        @Override
        public void resolve() {
            answer.add("{}");
        }

        @Override
        public void reject(String message) {
            answer.add("REJECTED " + message);
        }

        // Every other form of a refusal ends here
        @Override
        public void reject(String message, String code, Exception exception, JSObject data) {
            answer.add("REJECTED " + message + code + exception + data);
        }
    }

    private final SessionCoreTest.FakeWire wire = new SessionCoreTest.FakeWire();
    private final SessionCoreTest.MemoryVault vault = new SessionCoreTest.MemoryVault();
    private final SessionPlugin plugin = new SessionPlugin() {
        @Override
        void give(PluginCall call, Map<String, Object> answer) {
            ((Call) call).answer.add(String.valueOf(answer));
        }
    };
    private final List<String> heard = new ArrayList<>();

    private String call(String method, Object... options) throws Exception {
        Call call = new Call(method, map(options));
        SessionPlugin.class.getMethod(method, PluginCall.class).invoke(plugin, call);
        String answer = call.answer.poll(10, TimeUnit.SECONDS);
        assertTrue(method + " did not answer", answer != null);
        heard.add(method + " -> " + answer);
        return answer;
    }

    private static String[] methods() {
        TreeSet<String> names = new TreeSet<>();
        for (Method method : SessionPlugin.class.getMethods()) {
            if (method.isAnnotationPresent(PluginMethod.class) && method.getDeclaringClass() == SessionPlugin.class) names.add(method.getName());
        }
        return names.toArray(new String[0]);
    }

    private static Map<String, Object> secretPair() {
        return map("message", "", "data", map("token", "access-1", "token_expires_at", "2027-01-15T10:15:00+00:00", "refresh_token", SECRET, "refresh_token_expires_at", "2027-04-15T10:15:00+00:00"));
    }

    private void expectNothingOfIt() {
        for (String answer : heard) assertFalse(answer, answer.contains(SECRET) || answer.contains("refresh_token") || answer.contains("<refresh_token>"));
    }

    @Test
    public void noMethodOfThePluginGivesItToThePageAtAnyStepOfASession() throws Exception {
        plugin.start(new SessionCore(wire, vault, "Phone", "1.0.0"));
        // Every method the page can call; a new one has to be added here to pass
        String[] all = methods();
        assertEquals("[approval, claim, current, decline, device, refresh, selectAccount, signOut, storeGet, storeRemove, storeSet, verify]", Arrays.toString(all));

        for (String signIn : new String[] { "verify", "selectAccount", "approval", "claim", "decline" }) {
            wire.replies.add(new Wire.Reply(200, secretPair(), null));
            assertTrue(call(signIn).contains("status=200"));
        }
        // It is here, so the search below has something to find
        assertTrue(vault.values.containsValue(SECRET) || vault.values.toString().contains(SECRET));
        assertTrue(call("current").contains("access-1"));
        wire.replies.add(new Wire.Reply(200, secretPair(), null));
        assertTrue(call("refresh").contains("renewed"));
        wire.replies.add(new Wire.Reply(503, map("message", "", "data", map("refresh_token", SECRET)), null));
        call("refresh");
        call("device");
        // The names it is kept under, asked for as if they were the page's own
        for (String name : vault.names()) {
            call("storeGet", "key", name);
            call("storeGet", "key", name.replaceFirst("^.*[/:]", ""));
        }
        wire.replies.add(new Wire.Reply(200, map("message", "", "data", map("refresh_token", SECRET)), null));
        assertTrue(call("signOut").contains("told=true"));
        assertEquals(SECRET, wire.sent.get(wire.sent.size() - 1).body.get("refresh_token"));
        call("current");
        expectNothingOfIt();
    }

    @Test
    public void norDoesAnyFrozenAnswerOfTheServer() throws Exception {
        plugin.start(new SessionCore(wire, vault, "Phone", "1.0.0"));
        File dir = new File("").getAbsoluteFile();
        while (!new File(dir, "packages/api-spec/fixtures/customer").isDirectory()) dir = dir.getParentFile();
        int withToken = 0;
        for (String name : new File(dir, "packages/api-spec/fixtures/customer").list()) {
            if (!name.endsWith(".json")) continue;
            if (String.valueOf(fixture(name)).contains("refresh_token=")) withToken++;
            for (String method : new String[] { "verify", "selectAccount", "approval", "claim", "decline", "refresh" }) {
                wire.replies.add(new Wire.Reply(200, fixture(name), null));
                call(method);
                wire.replies.clear();
            }
        }
        assertTrue("fixtures with a refresh token: " + withToken, withToken >= 4);
        expectNothingOfIt();
    }

    @Test
    public void aFailureInsideSaysNothingOfTheRequest() throws Exception {
        plugin.start(new SessionCore((path, body, bearer) -> {
            throw new IllegalStateException("could not send " + SECRET);
        }, vault, "Phone", "1.0.0"));
        assertEquals("REJECTED session", call("verify", "phone", "+998901234567", "code", "1"));
        assertEquals("REJECTED session", call("storeSet", "key", "NOT A KEY", "value", SECRET));
        expectNothingOfIt();
    }
}
