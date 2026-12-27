package uz.rizqim.app.session;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.security.GeneralSecurityException;
import java.util.ArrayList;
import java.util.Base64;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import javax.crypto.AEADBadTagException;
import javax.crypto.Cipher;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * Values sealed with AES-256-GCM, the value's name as the associated data. What the process wrote or read is also kept in
 * memory: a phone whose key fails still has a working session until the app is closed. A key that fails now may work a
 * moment later ({@link Vault.Unreadable}); one that is gone for good is made anew, and what only it could open is dropped.
 */
final class SealedVault implements Vault {

    /** Where the sealed text lies. */
    interface Shelf {
        Map<String, String> all();

        /** All or none, on the disk when it returns; null removes. */
        void change(Map<String, String> changes);
    }

    interface Key {
        /** Made when there is none. */
        SecretKey get() throws GeneralSecurityException, IOException;

        void forget() throws GeneralSecurityException, IOException;

        /** The phone says that this key will never work again. */
        boolean isGone(Exception failure);
    }

    private static final String CIPHER = "AES/GCM/NoPadding";
    private static final int TAG_BITS = 128;
    private static final int TRIES = 3;
    private static final long BETWEEN_TRIES_MS = 60;
    /** On the shelf, not sealed: how many starts of the app in a row the key did not work. */
    static final String FAILED_STARTS = "failed_starts";
    /** A phone that never says why: after so many starts without the key it is taken for gone. */
    private static final int MOST_FAILED_STARTS = 5;

    private final Shelf shelf;
    private final Key key;
    private final Map<String, String> known = new HashMap<>();
    private boolean failureCounted;

    SealedVault(Shelf shelf, Key key) {
        this.shelf = shelf;
        this.key = key;
    }

    @Override
    public synchronized String read(String name) {
        if (known.containsKey(name)) return known.get(name);
        String sealed = shelf.all().get(name);
        if (sealed == null) return null;
        for (int tries = 1; ; tries++) {
            try {
                String value = open(name, sealed);
                known.put(name, value);
                worked();
                return value;
            } catch (AEADBadTagException | IllegalArgumentException e) {
                // Another key or a damaged value: it will never open again
                Map<String, String> gone = new HashMap<>();
                gone.put(name, null);
                shelf.change(gone);
                return null;
            } catch (GeneralSecurityException | IOException | RuntimeException e) {
                if (isLost(e, tries)) {
                    startOver();
                    return null;
                }
                if (tries == TRIES) throw new Unreadable();
                rest();
            }
        }
    }

    @Override
    public synchronized List<String> names() {
        List<String> names = new ArrayList<>(shelf.all().keySet());
        names.remove(FAILED_STARTS);
        for (String name : known.keySet()) if (known.get(name) != null && !names.contains(name)) names.add(name);
        return names;
    }

    @Override
    public synchronized void write(Map<String, String> changes) {
        known.putAll(changes);
        for (int tries = 1; ; tries++) {
            try {
                shelf.change(sealed(changes));
                return;
            } catch (GeneralSecurityException | IOException | RuntimeException e) {
                if (isLost(e, tries)) {
                    startOver();
                    return;
                }
                if (tries == TRIES) break;
                rest();
            }
        }
        // Never an old value beside a new one: an old refresh token sent again would end the session
        Map<String, String> gone = new HashMap<>();
        for (String name : changes.keySet()) gone.put(name, null);
        shelf.change(gone);
    }

    private boolean isLost(Exception failure, int tries) {
        if (key.isGone(failure)) return true;
        if (tries < TRIES || failureCounted) return false;
        failureCounted = true;
        String before = shelf.all().get(FAILED_STARTS);
        int starts = (before == null ? 0 : Integer.parseInt(before)) + 1;
        shelf.change(java.util.Collections.singletonMap(FAILED_STARTS, String.valueOf(starts)));
        return starts >= MOST_FAILED_STARTS;
    }

    private void worked() {
        if (shelf.all().containsKey(FAILED_STARTS)) shelf.change(java.util.Collections.singletonMap(FAILED_STARTS, null));
        failureCounted = false;
    }

    /** A new key; what this process knows is sealed with it, the rest is lost. */
    private void startOver() {
        Map<String, String> changes = new HashMap<>();
        for (String name : shelf.all().keySet()) changes.put(name, null);
        try {
            key.forget();
            changes.putAll(sealed(known));
        } catch (GeneralSecurityException | IOException | RuntimeException e) {
            // The phone makes no key at all: the process works from memory, and the next start is signed out
        }
        shelf.change(changes);
    }

    private Map<String, String> sealed(Map<String, String> values) throws GeneralSecurityException, IOException {
        Map<String, String> out = new HashMap<>();
        for (Map.Entry<String, String> entry : values.entrySet()) {
            out.put(entry.getKey(), entry.getValue() == null ? null : seal(entry.getKey(), entry.getValue()));
        }
        return out;
    }

    private String seal(String name, String value) throws GeneralSecurityException, IOException {
        Cipher cipher = Cipher.getInstance(CIPHER);
        cipher.init(Cipher.ENCRYPT_MODE, key.get());
        cipher.updateAAD(name.getBytes(StandardCharsets.UTF_8));
        byte[] sealed = cipher.doFinal(value.getBytes(StandardCharsets.UTF_8));
        return Base64.getEncoder().encodeToString(cipher.getIV()) + "." + Base64.getEncoder().encodeToString(sealed);
    }

    private String open(String name, String sealed) throws GeneralSecurityException, IOException {
        int dot = sealed.indexOf('.');
        if (dot < 0) throw new IllegalArgumentException("not sealed");
        byte[] start = Base64.getDecoder().decode(sealed.substring(0, dot));
        byte[] rest = Base64.getDecoder().decode(sealed.substring(dot + 1));
        Cipher cipher = Cipher.getInstance(CIPHER);
        cipher.init(Cipher.DECRYPT_MODE, key.get(), new GCMParameterSpec(TAG_BITS, start));
        cipher.updateAAD(name.getBytes(StandardCharsets.UTF_8));
        return new String(cipher.doFinal(rest), StandardCharsets.UTF_8);
    }

    private static void rest() {
        try {
            Thread.sleep(BETWEEN_TRIES_MS);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
        }
    }
}
