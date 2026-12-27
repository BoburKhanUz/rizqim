package uz.rizqim.app;

import java.util.Arrays;
import java.util.HashSet;
import java.util.Locale;
import java.util.Set;

/** Which addresses the page may hand to the rest of the phone. */
final class OutsideAddress {

    private static final Set<String> SCHEMES = new HashSet<>(Arrays.asList("https", "tel", "mailto", "geo"));

    enum Way { HERE, OUT, NOWHERE }

    private OutsideAddress() {}

    /** Never intent:, file:, content: or another app's own scheme: a link in a store's text must not reach into the phone. */
    static boolean isAllowed(String url) {
        if (url == null) return false;
        int colon = url.indexOf(':');
        if (colon < 0 || !SCHEMES.contains(url.substring(0, colon).toLowerCase(Locale.ROOT))) return false;
        return !url.regionMatches(true, 0, "https:", 0, 6) || isWebPage(url);
    }

    static boolean isWebPage(String url) {
        return url != null && url.matches("(?i)https://[^/\\s\\\\]+.*");
    }

    /** Where the page may go by itself (a link, a script, a redirect). `app`: the app's own address, without a path. */
    static Way wayOf(String url, String app) {
        if (url == null) return Way.NOWHERE;
        if (url.equals(app) || url.startsWith(app + "/") || url.startsWith(app + "?") || url.startsWith(app + "#")) return Way.HERE;
        return isAllowed(url) ? Way.OUT : Way.NOWHERE;
    }
}
