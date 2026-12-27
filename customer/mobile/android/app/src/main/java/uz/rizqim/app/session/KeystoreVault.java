package uz.rizqim.app.session;

import android.content.Context;
import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;
import java.nio.charset.StandardCharsets;
import java.security.GeneralSecurityException;
import java.security.KeyStore;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import javax.crypto.AEADBadTagException;
import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * A private preferences file whose values are encrypted with a key that never leaves the phone's Keystore (AES-256-GCM, the
 * value's name as the associated data). What the process wrote or read is also kept in memory: a phone whose Keystore
 * fails still has a working session until the app is closed, and is then simply signed out.
 */
final class KeystoreVault implements Vault {

    private static final String FILE = "rizqim.vault";
    private static final String KEYSTORE = "AndroidKeyStore";
    private static final String ALIAS = "rizqim.vault.v1";
    private static final String CIPHER = "AES/GCM/NoPadding";
    private static final int TAG_BITS = 128;

    private final SharedPreferences file;
    private final Map<String, String> known = new HashMap<>();

    KeystoreVault(Context context) {
        file = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
    }

    @Override
    public synchronized String read(String name) {
        if (known.containsKey(name)) return known.get(name);
        String sealed = file.getString(name, null);
        if (sealed == null) return null;
        try {
            String value = open(name, sealed);
            known.put(name, value);
            return value;
        } catch (AEADBadTagException | IllegalArgumentException e) {
            // Another key or a damaged value: it will never open again
            file.edit().remove(name).commit();
            return null;
        } catch (GeneralSecurityException | java.io.IOException | RuntimeException e) {
            return null; // the Keystore did not answer: maybe next time
        }
    }

    @Override
    public synchronized List<String> names() {
        List<String> names = new ArrayList<>(file.getAll().keySet());
        for (String name : known.keySet()) if (known.get(name) != null && !names.contains(name)) names.add(name);
        return names;
    }

    @Override
    public synchronized void write(Map<String, String> changes) {
        SharedPreferences.Editor edit = file.edit();
        known.putAll(changes);
        try {
            for (Map.Entry<String, String> change : changes.entrySet()) {
                if (change.getValue() == null) edit.remove(change.getKey());
                else edit.putString(change.getKey(), seal(change.getKey(), change.getValue()));
            }
        } catch (GeneralSecurityException | java.io.IOException | RuntimeException e) {
            // Never an old value beside a new one: an old refresh token sent again would end the session
            edit = file.edit();
            for (String name : changes.keySet()) edit.remove(name);
        }
        edit.commit();
    }

    private static String seal(String name, String value) throws GeneralSecurityException, java.io.IOException {
        Cipher cipher = Cipher.getInstance(CIPHER);
        cipher.init(Cipher.ENCRYPT_MODE, key());
        cipher.updateAAD(name.getBytes(StandardCharsets.UTF_8));
        byte[] sealed = cipher.doFinal(value.getBytes(StandardCharsets.UTF_8));
        return encode(cipher.getIV()) + "." + encode(sealed);
    }

    private static String open(String name, String sealed) throws GeneralSecurityException, java.io.IOException {
        int dot = sealed.indexOf('.');
        if (dot < 0) throw new IllegalArgumentException("not sealed");
        Cipher cipher = Cipher.getInstance(CIPHER);
        cipher.init(Cipher.DECRYPT_MODE, key(), new GCMParameterSpec(TAG_BITS, decode(sealed.substring(0, dot))));
        cipher.updateAAD(name.getBytes(StandardCharsets.UTF_8));
        return new String(cipher.doFinal(decode(sealed.substring(dot + 1))), StandardCharsets.UTF_8);
    }

    private static SecretKey key() throws GeneralSecurityException, java.io.IOException {
        KeyStore store = KeyStore.getInstance(KEYSTORE);
        store.load(null);
        KeyStore.Entry entry = store.getEntry(ALIAS, null);
        if (entry instanceof KeyStore.SecretKeyEntry) return ((KeyStore.SecretKeyEntry) entry).getSecretKey();
        KeyGenerator generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE);
        generator.init(
            new KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .build()
        );
        return generator.generateKey();
    }

    private static String encode(byte[] bytes) {
        return Base64.encodeToString(bytes, Base64.NO_WRAP);
    }

    private static byte[] decode(String text) {
        return Base64.decode(text, Base64.NO_WRAP);
    }
}
