package uz.rizqim.app.session;

import java.util.List;
import java.util.Map;

/** Named strings, encrypted at rest. */
interface Vault {
    /** null: not there, or no longer readable. */
    String read(String name);

    List<String> names();

    /** All changes at once or none (a null value removes the name), on the disk when it returns. */
    void write(Map<String, String> changes);
}
