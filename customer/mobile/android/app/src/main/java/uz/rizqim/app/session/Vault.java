package uz.rizqim.app.session;

import java.util.List;
import java.util.Map;

/** Named strings, encrypted at rest. */
interface Vault {
    /** The one name whose value is no secret: it lies unsealed, so it is written and read also while the phone's key fails. */
    String SIGNING_OUT = "signing_out";

    /** null: not there, or it can never be opened again. What only cannot be opened now is {@link Unreadable}. */
    String read(String name);

    List<String> names();

    /**
     * All changes at once or none (a null value removes the name), on the disk when it returns. What the phone cannot seal or
     * store now is known to this process alone, and tried again by every later read and write and by {@link #settle}.
     */
    void write(Map<String, String> changes);

    /** As write; false: the phone cannot seal these values now, and nothing has changed. */
    boolean writeIfSealed(Map<String, String> changes);

    /** Tries once more what could not be written. */
    void settle();

    /**
     * What a new process would find is what was written last, or, where the disk does not take that, nothing at all: the
     * whole file is deleted, which needs no space. This process goes on with everything it knows, and stores all of it once
     * the disk takes it. false: not even that, an older state still lies there.
     */
    boolean dropOld();

    /** The value is there and the phone did not open it: nobody may take it for missing. */
    final class Unreadable extends RuntimeException {}
}
