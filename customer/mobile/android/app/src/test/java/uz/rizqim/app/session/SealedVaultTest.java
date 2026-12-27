package uz.rizqim.app.session;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;
import static org.junit.Assert.fail;

import android.content.SharedPreferences;
import java.io.IOException;
import java.lang.reflect.Proxy;
import java.security.GeneralSecurityException;
import java.security.InvalidKeyException;
import java.util.ArrayList;
import java.util.Collections;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import javax.crypto.SecretKey;
import javax.crypto.spec.SecretKeySpec;
import org.junit.Test;

public class SealedVaultTest {

    /** The private file as Android keeps it: what the process sees (`values`) and what a killed process leaves (`landed`). */
    static final class Disk implements SealedVault.Shelf {

        final Map<String, String> values = new HashMap<>();
        /** The disk after every change that reached it, oldest first. */
        final List<Map<String, String>> landed = new ArrayList<>();
        private Map<String, String> atTheStart = new HashMap<>();
        volatile boolean full;
        /** Not even the file can be deleted. */
        volatile boolean stuck;

        /** What a new process finds when the last one died with `left` on the disk. */
        static Disk of(Map<String, String> left) {
            Disk disk = new Disk();
            disk.values.putAll(left);
            disk.atTheStart = left;
            return disk;
        }

        /** What is there for the next process if this one dies now. */
        synchronized Map<String, String> left() {
            return landed.isEmpty() ? atTheStart : landed.get(landed.size() - 1);
        }

        @Override
        public synchronized Map<String, String> all() {
            return new HashMap<>(values);
        }

        @Override
        public synchronized void change(Map<String, String> changes) throws IOException {
            for (Map.Entry<String, String> change : changes.entrySet()) {
                if (change.getValue() == null) values.remove(change.getKey());
                else values.put(change.getKey(), change.getValue());
            }
            if (full) throw new IOException("full");
            landed.add(new HashMap<>(values));
        }

        @Override
        public synchronized boolean erase() {
            if (stuck) return false;
            landed.add(new HashMap<>());
            return true;
        }
    }

    /** The phone's Keystore, with everything that goes wrong in it. */
    static final class PhoneKey implements SealedVault.Key {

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
        assertNull(start().read("session/refresh"));
        assertEquals("r2", vault.read("session/refresh"));
    }

    @Test
    public void aPairThatCouldNotBeSealedIsTriedAgainByTheNextReadWriteOrResume() {
        Runnable[] next = new Runnable[3];
        for (int way = 0; way < next.length; way++) {
            SealedVault vault = start();
            next[0] = () -> vault.read("install");
            next[1] = () -> put(vault, "page/a", "x");
            next[2] = vault::settle;
            put(vault, "session/refresh", "r1");
            key.failures = 1000;
            put(vault, "session/refresh", "r2");
            next[way].run(); // still not
            assertFalse(disk.values.containsKey("session/refresh"));
            assertEquals("r2", vault.read("session/refresh"));
            key.failures = 0;
            next[way].run();
            assertEquals("r2", start().read("session/refresh"));
        }
    }

    @Test
    public void whatWasRemovedMeanwhileIsNotBroughtBack() {
        SealedVault vault = start();
        key.failures = 1000;
        put(vault, "session/refresh", "r1");
        put(vault, "session/refresh", null);
        key.failures = 0;
        vault.settle();
        assertNull(vault.read("session/refresh"));
        assertEquals("[]", start().names().toString());
    }

    @Test
    public void aFullDiskIsAFailedWriteAndIsTriedAgain() {
        SealedVault vault = start();
        put(vault, "session/refresh", "r1");
        disk.full = true;
        put(vault, "session/refresh", "r2");
        assertEquals("r2", vault.read("session/refresh"));
        // What a process killed now leaves is the old pair: the server takes its token again while nothing of r2 was used
        assertEquals("r1", new SealedVault(Disk.of(disk.landed.get(disk.landed.size() - 1)), key).read("session/refresh"));
        disk.full = false;
        vault.settle();
        assertEquals("r2", new SealedVault(Disk.of(disk.landed.get(disk.landed.size() - 1)), key).read("session/refresh"));
        assertEquals("a full disk says nothing about the key", 1, key.made);
        assertFalse(disk.values.containsKey(SealedVault.FAILED_STARTS));
    }

    @Test
    public void valuesThatCannotBeSealedNowChangeNothingWhenAskedSo() {
        SealedVault vault = start();
        put(vault, "a", "x");
        key.failures = 1000;
        Map<String, String> changes = new HashMap<>();
        changes.put("a", null);
        changes.put("b", "y");
        assertFalse(vault.writeIfSealed(changes));
        key.failures = 0;
        assertEquals("x", vault.read("a"));
        assertNull(start().read("b"));
        assertTrue(vault.writeIfSealed(changes));
        assertEquals("[b]", start().names().toString());
    }

    @Test
    public void theMarkOfASignOutNeedsNoKeyAndOutlivesIt() {
        SealedVault vault = start();
        key.failures = 1000;
        put(vault, Vault.SIGNING_OUT, "1");
        assertEquals("1", start().read(Vault.SIGNING_OUT));
        key.failures = 0;
        put(vault, "a", "x");
        key.gone = true;
        assertNull(start().read("a"));
        assertEquals("1", start().read(Vault.SIGNING_OUT));
        put(start(), Vault.SIGNING_OUT, null);
        assertNull(start().read(Vault.SIGNING_OUT));
    }

    @Test
    public void whatTheDiskDoesNotTakeLeavesNothingOldThereWhenAskedSo() {
        SealedVault vault = start();
        put(vault, "install", "i-1");
        put(vault, "session/refresh", "r1");
        assertTrue(vault.dropOld());
        assertEquals("nothing to drop", 2, disk.left().size());
        disk.full = true;
        put(vault, "session/refresh", null);
        assertEquals(2, disk.left().size());
        assertTrue(vault.dropOld());
        assertEquals("{}", disk.left().toString());
        assertEquals("i-1", vault.read("install"));
        assertNull(vault.read("session/refresh"));
        // With room again everything this process knows is back, not only what was written last
        disk.full = false;
        vault.settle();
        assertEquals("i-1", new SealedVault(Disk.of(disk.left()), key).read("install"));

        disk.full = true;
        disk.stuck = true;
        put(vault, "install", null);
        assertFalse(vault.dropOld());
        disk.full = false;
        assertTrue(vault.dropOld());
        assertEquals("{}", disk.left().toString());
    }

    @Test
    public void thePhonesOwnFileIsDeletedWhole() {
        for (boolean gone : new boolean[] { true, false }) assertEquals(gone, new KeystoreVault.Preferences(null, () -> gone).erase());
    }

    /** The phone's own file: `commit()` answers whether the disk took it. */
    @Test
    public void aCommitThatAnswersFalseIsAFailedWrite() throws Exception {
        for (boolean took : new boolean[] { true, false }) {
            List<String> calls = new ArrayList<>();
            Object[] edit = new Object[1];
            edit[0] = Proxy.newProxyInstance(getClass().getClassLoader(), new Class<?>[] { SharedPreferences.Editor.class }, (self, method, args) -> {
                calls.add(method.getName());
                return method.getName().equals("commit") ? (Object) took : edit[0];
            });
            SharedPreferences file = (SharedPreferences) Proxy.newProxyInstance(getClass().getClassLoader(), new Class<?>[] { SharedPreferences.class }, (self, method, args) -> edit[0]);
            boolean failed = false;
            try {
                new KeystoreVault.Preferences(file, () -> true).change(Collections.singletonMap("a", "x"));
            } catch (IOException e) {
                failed = true;
            }
            assertEquals(!took, failed);
            assertEquals("[putString, commit]", calls.toString());
        }
    }
}
