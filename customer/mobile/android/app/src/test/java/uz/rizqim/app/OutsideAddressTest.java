package uz.rizqim.app;

import static org.junit.Assert.assertFalse;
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
}
