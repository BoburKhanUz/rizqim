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

    /** The address with its scheme in small letters: Android looks for who opens it by the exact letters. */
    static String normal(String url) {
        int colon = url == null ? -1 : url.indexOf(':');
        return colon < 0 ? url : url.substring(0, colon).toLowerCase(Locale.ROOT) + url.substring(colon);
    }

    /** Never intent:, file:, content: or another app's own scheme: a link in a store's text must not reach into the phone. */
    static boolean isAllowed(String address) {
        if (address == null) return false;
        String url = normal(address);
        int colon = url.indexOf(':');
        if (colon < 0 || !SCHEMES.contains(url.substring(0, colon))) return false;
        return !url.startsWith("https:") || isWebPage(url);
    }

    static boolean isWebPage(String url) {
        return url != null && url.matches("(?i)https://[^/\\s\\\\]+.*");
    }

    /** Where the page may go by itself (a link, a script, a redirect). `app`: the app's own address, without a path. */
    static Way wayOf(String address, String app) {
        if (address == null) return Way.NOWHERE;
        String url = normal(address);
        if (url.equals(app) || url.startsWith(app + "/") || url.startsWith(app + "?") || url.startsWith(app + "#")) return Way.HERE;
        return isAllowed(url) ? Way.OUT : Way.NOWHERE;
    }
}
