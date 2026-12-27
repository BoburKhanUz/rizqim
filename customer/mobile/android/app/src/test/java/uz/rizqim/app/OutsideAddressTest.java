package uz.rizqim.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class OutsideAddressTest {

    @Test
    public void webPagesAndCallsGoOut() {
        for (String url : new String[] { "https://t.me/share/url?url=x", "HTTPS://rizqim.uz", "tel:+998901234567", "mailto:a@example.uz", "geo:41.3,69.2" }) {
            assertTrue(url, OutsideAddress.isAllowed(url));
        }
    }

    @Test
    public void nothingElseDoes() {
        for (String url : new String[] { null, "", "https:", "https:///x", "http://rizqim.uz", "intent://x#Intent;end", "file:///sdcard/x", "content://x", "javascript:alert(1)", "rizqim://pay/1", "/orders", " https://x" }) {
            assertFalse(String.valueOf(url), OutsideAddress.isAllowed(url));
        }
    }

    @Test
    public void thePageMovesInsideTheAppOnly() {
        String app = "https://localhost";
        for (String url : new String[] { "https://localhost", "https://localhost/", "https://localhost/orders?x=1#y" }) {
            assertEquals(url, OutsideAddress.Way.HERE, OutsideAddress.wayOf(url, app));
        }
        for (String url : new String[] { "https://t.me/x", "tel:+998901234567", "https://localhost.evil.example/", "https://localhost@evil.example/", "https://localhost:8443/" }) {
            assertEquals(url, OutsideAddress.Way.OUT, OutsideAddress.wayOf(url, app));
        }
        for (String url : new String[] { null, "", "http://localhost/", "intent://x#Intent;end", "file:///sdcard/x", "content://x", "javascript:alert(1)", "data:text/html,x", "blob:https://localhost/1", "rizqim://pay/1", "market://details?id=x" }) {
            assertEquals(String.valueOf(url), OutsideAddress.Way.NOWHERE, OutsideAddress.wayOf(url, app));
        }
    }

    @Test
    public void thePaymentTabTakesWebPagesOnly() {
        assertTrue(OutsideAddress.isWebPage("https://pay.example.uz/1?x=2"));
        for (String url : new String[] { null, "", "http://pay.example.uz", "tel:1", "intent://x", "https:///x" }) assertFalse(String.valueOf(url), OutsideAddress.isWebPage(url));
    }

    /** Android compares schemes letter by letter: "HTTPS://" would open nothing. */
    @Test
    public void theSchemeGoesOutInSmallLetters() {
        assertEquals("https://Rizqim.uz/Osh?A=B", OutsideAddress.normal("HTTPS://Rizqim.uz/Osh?A=B"));
        assertEquals("tel:+998901234567", OutsideAddress.normal("Tel:+998901234567"));
        for (String same : new String[] { "", "/Orders", "https://t.me/x", "Osh" }) assertEquals(same, OutsideAddress.normal(same));
        assertNull(OutsideAddress.normal(null));
        assertEquals(OutsideAddress.Way.HERE, OutsideAddress.wayOf("HTTPS://localhost/orders", "https://localhost"));
        assertEquals(OutsideAddress.Way.NOWHERE, OutsideAddress.wayOf("INTENT://x#Intent;end", "https://localhost"));
    }
}
