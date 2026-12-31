package uz.rizqim.app;

/** The text on the phone's clipboard, if it was copied after a given moment. */
final class CopiedText {

    /** Longer than any message with a code. */
    static final int LONGEST = 1_000;

    /** The clipboard as ShellPlugin sees it. The first two only read the clip's description, which the system tells nobody about. */
    interface Board {
        boolean holdsText();

        /** Epoch ms; 0: unknown. */
        long copiedAt();

        /** Android 12+ shows the person that the app read the clipboard. */
        CharSequence read();
    }

    final String text;
    final long copiedAt;

    private CopiedText(String text, long copiedAt) {
        this.text = text;
        this.copiedAt = copiedAt;
    }

    /** null: nothing newer, or no plain text. */
    static CopiedText newerThan(long moment, Board board) {
        if (!board.holdsText()) return null;
        long copiedAt = board.copiedAt();
        if (copiedAt <= moment) return null;
        CharSequence text = board.read();
        // A long one is not worth handing to the page, but it was read: the page must not ask for it again
        return new CopiedText(text == null || text.length() > LONGEST ? "" : text.toString(), copiedAt);
    }
}
