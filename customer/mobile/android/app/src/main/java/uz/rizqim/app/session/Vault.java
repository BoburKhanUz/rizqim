package uz.rizqim.app.session;

import java.util.List;
import java.util.Map;

/** Named strings, encrypted at rest. */
interface Vault {
    /** null: not there, or it can never be opened again. What only cannot be opened now is {@link Unreadable}. */
    String read(String name);

    List<String> names();

    /** All changes at once or none (a null value removes the name), on the disk when it returns. */
    void write(Map<String, String> changes);

    /** The value is there and the phone did not open it: nobody may take it for missing. */
    final class Unreadable extends RuntimeException {}
}
