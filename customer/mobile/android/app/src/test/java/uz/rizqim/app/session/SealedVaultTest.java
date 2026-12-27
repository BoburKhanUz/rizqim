package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;
import static org.junit.Assert.fail;

import java.security.GeneralSecurityException;
import java.security.InvalidKeyException;
import java.util.Collections;
import java.util.HashMap;
import java.util.Map;
import javax.crypto.SecretKey;
import javax.crypto.spec.SecretKeySpec;
import org.junit.Test;

public class SealedVaultTest {

    private static final class Disk implements SealedVault.Shelf {

        final Map<String, String> values = new HashMap<>();

        @Override
        public Map<String, String> all() {
            return new HashMap<>(values);
        }

        @Override
        public void change(Map<String, String> changes) {
            for (Map.Entry<String, String> change : changes.entrySet()) {
                if (change.getValue() == null) values.remove(change.getKey());
                else values.put(change.getKey(), change.getValue());
            }
        }
    }

    /** The phone's Keystore, with everything that goes wrong in it. */
    private static final class PhoneKey implements SealedVault.Key {

        int made;
        SecretKey key;
        int failures;
        boolean gone;

        @Override
        public SecretKey get() throws GeneralSecurityException {
            if (gone) throw new InvalidKeyException("gone");
            if (failures > 0) {
                failures--;
                throw new GeneralSecurityException("busy");
            }
            if (key == null) key = new SecretKeySpec(new byte[] { (byte) ++made, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16 }, "AES");
            return key;
        }

        @Override
        public void forget() {
            key = null;
            gone = false;
            failures = 0;
        }

        @Override
        public boolean isGone(Exception failure) {
            return failure instanceof InvalidKeyException;
        }
    }

    private final Disk disk = new Disk();
    private final PhoneKey key = new PhoneKey();

    /** A new start of the app. */
    private SealedVault start() {
        return new SealedVault(disk, key);
    }

    private static void put(Vault vault, String name, String value) {
        vault.write(Collections.singletonMap(name, value));
    }

    private static void expectUnreadable(Vault vault, String name) {
        try {
            vault.read(name);
        } catch (Vault.Unreadable e) {
            return;
        }
        fail("taken for missing: " + name);
    }

    @Test
    public void aValueOutlivesTheProcessAndLiesSealed() {
        put(start(), "install", "i-1");
        assertEquals("i-1", start().read("install"));
        assertFalse(disk.values.toString().contains("i-1"));
        assertEquals(Collections.singletonList("install"), start().names());
        put(start(), "install", null);
        assertNull(start().read("install"));
    }

    @Test
    public void aValueMovedToAnotherNameOrDamagedNeverOpens() {
        put(start(), "a", "x");
        disk.values.put("b", disk.values.get("a"));
        disk.values.put("c", "nonsense");
        assertNull(start().read("b"));
        assertNull(start().read("c"));
        assertEquals("[a]", disk.values.keySet().toString());
    }

    @Test
    public void aKeyThatFailsForAMomentIsAskedAgain() {
        put(start(), "a", "x");
        key.failures = 2;
        assertEquals("x", start().read("a"));
        SealedVault vault = start();
        key.failures = 2;
        put(vault, "b", "y");
        assertEquals("y", start().read("b"));
    }

    @Test
    public void aFailedReadIsNeverAMissingValue() {
        put(start(), "install", "i-1");
        SealedVault vault = start();
        key.failures = 1000;
        expectUnreadable(vault, "install");
        assertTrue(vault.names().toString(), vault.names().contains("install") && vault.names().size() == 1);
        key.failures = 0;
        assertEquals("i-1", vault.read("install"));
    }

    @Test
    public void aKeyThatIsGoneIsMadeAnewAndWhatIsKnownIsSealedWithIt() {
        SealedVault vault = start();
        put(vault, "old", "x");
        vault = start();
        put(vault, "session/refresh", "r1");
        key.gone = true;
        assertNull(vault.read("old"));
        assertEquals("r1", vault.read("session/refresh"));
        assertEquals(2, key.made);
        assertEquals("r1", start().read("session/refresh"));
        assertEquals("[session/refresh]", disk.values.keySet().toString());

        key.gone = true;
        put(vault, "session/refresh", "r2");
        assertEquals("r2", start().read("session/refresh"));
        assertEquals(3, key.made);
    }

    @Test
    public void aKeyThatNeverSaysWhyIsTakenForGoneAfterFiveStartsInARow() {
        put(start(), "a", "x");
        for (int starts = 1; starts < 5; starts++) {
            SealedVault vault = start();
            key.failures = 1000;
            expectUnreadable(vault, "a");
            expectUnreadable(vault, "a"); // the same start counts once
        }
        SealedVault fifth = start();
        assertNull(fifth.read("a"));
        put(fifth, "a", "z");
        assertEquals("z", start().read("a"));
        assertEquals(2, key.made);
    }

    @Test
    public void aStartThatWorkedBeginsTheCountAgain() {
        put(start(), "a", "x");
        for (int starts = 1; starts < 12; starts++) {
            key.failures = starts % 4 == 0 ? 0 : 1000;
            if (starts % 4 == 0) assertEquals("x", start().read("a"));
            else expectUnreadable(start(), "a");
        }
    }

    @Test
    public void aPairThatCannotBeSealedLeavesNoOldOneBehind() {
        SealedVault vault = start();
        put(vault, "session/refresh", "r1");
        key.failures = 1000;
        put(vault, "session/refresh", "r2");
        key.failures = 0;
        assertEquals("r2", vault.read("session/refresh"));
        assertNull(start().read("session/refresh"));
    }
}
