package uz.rizqim.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertTrue;

import com.getcapacitor.JSObject;
import com.getcapacitor.PluginCall;
import java.util.ArrayList;
import java.util.List;
import org.junit.Test;

/** ShellPlugin.copiedText as Capacitor calls it: what it reads of the clipboard, and every word it gives to the page. */
public class CopiedTextTest {

    private static final long ASKED = 1_798_700_000_000L;

    private final List<String> looks = new ArrayList<>();
    private boolean holdsText = true;
    private long copiedAt = ASKED + 1;
    private CharSequence text = "482193";
    private RuntimeException refusal;
    private Runnable waiting;

    private final ShellPlugin plugin = new ShellPlugin() {
        @Override
        void whenInFront(Runnable work) {
            waiting = work;
        }

        @Override
        CopiedText.Board clipboard() {
            if (refusal != null) throw refusal;
            return new CopiedText.Board() {
                @Override
                public boolean holdsText() {
                    looks.add("kind");
                    return holdsText;
                }

                @Override
                public long copiedAt() {
                    looks.add("time");
                    return copiedAt;
                }

                @Override
                public CharSequence read() {
                    looks.add("TEXT");
                    return text;
                }
            };
        }
    };

    private static final class Call extends PluginCall {

        /** The very text Capacitor posts to the page. */
        String answer;
        String refused;

        Call(JSObject options) {
            super(null, "RizqimShell", "1", "copiedText", options);
        }

        @Override
        public void resolve(JSObject data) {
            answer = data.toString();
        }

        @Override
        public void reject(String message) {
            refused = message;
        }
    }

    private String copiedAfter(long moment) {
        Call call = new Call(new JSObject().put("after", moment));
        plugin.copiedText(call);
        waiting.run();
        return call.answer;
    }

    private static String answer(String text) {
        return new JSObject().put("text", text).put("at", ASKED + 1).toString();
    }

    @Test
    public void aNewerTextIsHandedOverWithItsTime() {
        assertEquals(answer("482193"), copiedAfter(ASKED));
        assertEquals(List.of("kind", "time", "TEXT"), looks);
    }

    @Test
    public void anOlderOneOrTheSameAgainIsNotRead() {
        for (long at : new long[] { 0, ASKED - 1, ASKED }) {
            copiedAt = at;
            assertEquals("{}", copiedAfter(ASKED));
        }
        assertTrue(looks.toString(), !looks.contains("TEXT"));
    }

    @Test
    public void aPictureOrAnEmptyClipboardIsNotRead() {
        holdsText = false;
        assertEquals("{}", copiedAfter(ASKED));
        assertEquals(List.of("kind"), looks);
    }

    @Test
    public void aLongTextStaysOnThePhoneButCountsAsRead() {
        for (CharSequence unfit : new CharSequence[] { "4".repeat(CopiedText.LONGEST + 1), null }) {
            text = unfit;
            assertEquals(answer(""), copiedAfter(ASKED));
        }
    }

    @Test
    public void nothingIsLookedAtBeforeTheWindowHasTheFocus() {
        Call call = new Call(new JSObject().put("after", ASKED));
        plugin.copiedText(call);
        assertTrue(looks.isEmpty());
        assertEquals(null, call.answer);
        waiting.run();
        assertEquals(answer("482193"), call.answer);
    }

    @Test
    public void aClipboardThatRefusesIsAnEmptyOne() {
        refusal = new SecurityException("clipboard");
        assertEquals("{}", copiedAfter(ASKED));
    }

    @Test
    public void withoutAMomentNothingIsLookedAt() {
        Call call = new Call(new JSObject());
        plugin.copiedText(call);
        assertEquals("after", call.refused);
        assertEquals(null, waiting);
    }
}
