package uz.rizqim.app.session;

import android.content.Context;
import android.content.SharedPreferences;
import android.os.Build;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyPermanentlyInvalidatedException;
import android.security.keystore.KeyProperties;
import java.io.IOException;
import java.security.GeneralSecurityException;
import java.security.KeyStore;
import java.util.HashMap;
import java.util.Map;
import java.util.function.BooleanSupplier;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;

/** The phone's side of {@link SealedVault}: a private preferences file, and a key that never leaves the phone's Keystore. */
final class KeystoreVault {

    private static final String FILE = "rizqim.vault";
    private static final String KEYSTORE = "AndroidKeyStore";
    private static final String ALIAS = "rizqim.vault.v1";

    private KeystoreVault() {}

    static Vault open(Context context) {
        return new SealedVault(new Preferences(context.getSharedPreferences(FILE, Context.MODE_PRIVATE), () -> context.deleteSharedPreferences(FILE)), new PhoneKey());
    }

    static final class Preferences implements SealedVault.Shelf {

        private final SharedPreferences file;
        private final BooleanSupplier delete;

        Preferences(SharedPreferences file, BooleanSupplier delete) {
            this.file = file;
            this.delete = delete;
        }

        @Override
        public Map<String, String> all() {
            Map<String, String> all = new HashMap<>();
            for (Map.Entry<String, ?> entry : file.getAll().entrySet()) all.put(entry.getKey(), String.valueOf(entry.getValue()));
            return all;
        }

        @Override
        public void change(Map<String, String> changes) throws IOException {
            SharedPreferences.Editor edit = file.edit();
            for (Map.Entry<String, String> change : changes.entrySet()) edit.putString(change.getKey(), change.getValue()); // null removes
            // The process already sees the change; the next commit writes the whole file again
            if (!edit.commit()) throw new IOException("not on the disk");
        }

        /** The file and Android's backup of it. `file` is this process's copy: it keeps its values, and its next commit writes them all. */
        @Override
        public boolean erase() {
            return delete.getAsBoolean();
        }
    }

    private static final class PhoneKey implements SealedVault.Key {

        @Override
        public SecretKey get() throws GeneralSecurityException, IOException {
            KeyStore.Entry entry = store().getEntry(ALIAS, null);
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

        @Override
        public void forget() throws GeneralSecurityException, IOException {
            store().deleteEntry(ALIAS);
        }

        @Override
        public boolean isGone(Exception failure) {
            int depth = 0;
            for (Throwable cause = failure; cause != null && depth < 10; cause = cause.getCause(), depth++) {
                if (cause instanceof KeyPermanentlyInvalidatedException) return true;
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && cause instanceof android.security.KeyStoreException) {
                    int code = ((android.security.KeyStoreException) cause).getNumericErrorCode();
                    if (code == android.security.KeyStoreException.ERROR_KEY_CORRUPTED || code == android.security.KeyStoreException.ERROR_KEY_DOES_NOT_EXIST) return true;
                }
            }
            return false;
        }

        private static KeyStore store() throws GeneralSecurityException, IOException {
            KeyStore store = KeyStore.getInstance(KEYSTORE);
            store.load(null);
            return store;
        }
    }
}
