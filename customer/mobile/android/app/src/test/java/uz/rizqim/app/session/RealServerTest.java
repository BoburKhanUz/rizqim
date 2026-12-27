package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNotEquals;
import static org.junit.Assert.assertNotNull;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;
import static org.junit.Assume.assumeTrue;
import static uz.rizqim.app.session.SessionCoreTest.map;

import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Paths;
import java.util.List;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import org.json.JSONObject;
import org.junit.Before;
import org.junit.Test;

/** The session against the real backend: scripts/check-server.sh starts it. Skipped everywhere else. */
public class RealServerTest {

    private static final String SERVER = System.getenv("RIZQIM_SERVER");

    static {
        // The JVM alone repeats a POST by itself when the answer is lost; here SessionCore has to do it, as on a phone
        System.setProperty("sun.net.http.retryPost", "false");
    }

    private final HttpWire wire = new HttpWire(SERVER);
    private final SessionCoreTest.MemoryVault vault = new SessionCoreTest.MemoryVault();
    private final SessionCore core = new SessionCore(wire, vault, "Pixel 8", "1.4.0");

    @Before
    public void onlyWithAServer() {
        assumeTrue(SERVER != null);
    }

    private static void say(String line) {
        System.out.println("real server: " + line);
    }

    /** Asks for a code as the page does, and reads it from the server's log, where the SMS went. */
    private Map<String, Object> signIn(String phone) throws Exception {
        assertEquals(200, wire.post("/auth/phone/send-code", map("phone", phone, "client", "customer_mobile"), null).status);
        Pattern sms = Pattern.compile("SMS Mocked to " + Pattern.quote(phone) + ".*?(\\d{6})\\b");
        String code = null;
        for (int i = 0; i < 100 && code == null; i++) {
            Matcher found = sms.matcher(new String(Files.readAllBytes(Paths.get(System.getenv("RIZQIM_SERVER_LOG"))), StandardCharsets.UTF_8));
            while (found.find()) code = found.group(1);
            if (code == null) Thread.sleep(50);
        }
        assertNotNull("no SMS in the log", code);
        Map<String, Object> answer = core.verify(phone, code);
        assertEquals(String.valueOf(answer), 200, answer.get("status"));
        assertNotNull(core.current());
        assertFalse(String.valueOf(answer).contains("refresh_token"));
        return answer;
    }

    private String access() {
        return (String) core.current().get("accessToken");
    }

    private Map<String, Object> page(String method, String path, String body) throws Exception {
        HttpURLConnection connection = (HttpURLConnection) new URL(SERVER + path).openConnection();
        connection.setRequestMethod(method);
        connection.setRequestProperty("Accept", "application/json");
        connection.setRequestProperty("Authorization", "Bearer " + access());
        if (body != null) {
            connection.setRequestProperty("Content-Type", "application/json");
            connection.setDoOutput(true);
            connection.getOutputStream().write(body.getBytes(StandardCharsets.UTF_8));
        }
        assertEquals(method + " " + path, 200, connection.getResponseCode());
        try (InputStream in = connection.getInputStream()) {
            return Json.read(new JSONObject(new String(in.readAllBytes(), StandardCharsets.UTF_8)));
        }
    }

    private int refusalOf(String refresh, String device) {
        return wire.post("/auth/refresh", map("refresh_token", refresh, "device_uuid", device), null).status;
    }

    @Test
    public void aSessionFromTheFirstCodeToTheNextPerson() throws Exception {
        Map<String, Object> first = signIn("+998901234567");
        String install = vault.read("install");
        String device = (String) core.device().get("sessionDevice");
        assertNotNull(device);
        assertNotEquals("the server names the device itself", install, device);
        say("signed in; the server's device is not the install id");

        String[] access = { access(), null, null };
        for (int i = 1; i <= 2; i++) {
            assertEquals("renewed", core.refresh().get("state"));
            access[i] = access();
            assertNotEquals(access[i - 1], access[i]);
        }
        page("GET", "/user", null);
        say("refreshed twice, the last access token is good");

        // The server hears the request, spends the token, and its answer never arrives
        String spent = vault.read("session/refresh");
        assertEquals(200, wire.post("/__lose", map(), null).status);
        assertEquals("renewed", core.refresh().get("state"));
        assertNotEquals(spent, vault.read("session/refresh"));
        page("GET", "/user", null);
        assertEquals("renewed", core.refresh().get("state"));
        say("a lost answer: repeated with the same token, renewed, and the session goes on");

        page("PUT", "/devices/" + device + "/push-token", "{\"push_token\":\"not-a-real-token\"}");
        List<?> devices = (List<?>) page("GET", "/devices", null).get("data");
        assertEquals(1, devices.size());
        assertEquals(device, ((Map<?, ?>) devices.get(0)).get("uuid"));
        assertEquals(true, ((Map<?, ?>) devices.get(0)).get("has_push_token"));
        say("the push token is on the session's own device, the only one");

        core.storeSet("checkout-attempt:1", "open");
        String last = vault.read("session/refresh");
        assertEquals(map("told", true), core.signOut());
        assertNull(core.current());
        assertEquals(401, refusalOf(last, device));
        say("signed out; the refresh token is refused");

        Map<String, Object> second = signIn("+998907654321");
        assertNotEquals(idOf(first), idOf(second));
        assertNotEquals(device, core.device().get("sessionDevice"));
        assertEquals("the same phone", install, vault.read("install"));
        assertNull(core.storeGet("checkout-attempt:1"));
        assertEquals("renewed", core.refresh().get("state"));
        say("another person on the same phone: another device, nothing of the first, refreshed");

        // A sign-out nobody hears
        last = vault.read("session/refresh");
        String secondDevice = (String) core.device().get("sessionDevice");
        assertEquals(200, wire.post("/__cut", map(), null).status);
        assertEquals(map("told", false), core.signOut());
        core.resendSignOuts();
        assertNull(vault.read("unheard_sign_outs"));
        assertEquals(401, refusalOf(last, secondDevice));
        say("a sign-out the server did not hear was sent again; the refresh token is refused");
    }

    /**
     * Killed in the middle of a sign-out: the server gave the refresh its new pair, the phone wrote down only that the person
     * left. The next start has the spent token alone, and the pair nobody received is refused all the same.
     */
    @Test
    public void aSignOutCutOffAfterARefreshEndsThePairThePhoneNeverSaw() throws Exception {
        signIn("+998900000004");
        String device = (String) core.device().get("sessionDevice");
        Wire.Reply answer = wire.post("/auth/refresh", map("refresh_token", vault.read("session/refresh"), "device_uuid", device), null);
        assertEquals(200, answer.status);
        String lost = (String) ((Map<?, ?>) answer.body.get("data")).get("refresh_token");
        assertNotNull(lost);
        vault.write(java.util.Collections.singletonMap(Vault.SIGNING_OUT, "1"));

        SessionCore next = new SessionCore(wire, vault, "Pixel 8", "1.4.0");
        assertNull(next.current());
        next.resendSignOuts();
        assertEquals("[install]", vault.names().toString());
        assertEquals(401, refusalOf(lost, device));
        say("killed in the middle of a sign-out: finished at the next start, the lost pair is refused");
    }

    /** What the app did before: it is the reason why SessionCore keeps the server's device. */
    @Test
    public void theInstallIdInPlaceOfTheDeviceEndsTheWholeSession() throws Exception {
        signIn("+998900000003");
        assertEquals(401, refusalOf(vault.read("session/refresh"), vault.read("install")));
        assertEquals(map("state", "ended", "reason", "refresh_invalid"), core.refresh());
        say("the install id as device_uuid: 401, and the session is gone");
    }

    private static Object idOf(Map<String, Object> answer) {
        return ((Map<?, ?>) ((Map<?, ?>) answer.get("data")).get("user")).get("id");
    }
}
