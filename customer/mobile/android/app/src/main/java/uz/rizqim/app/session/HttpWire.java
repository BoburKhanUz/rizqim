package uz.rizqim.app.session;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Map;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * POSTs JSON to the server the app was built for, and to no other: redirects are not followed.
 *
 * There is no limit for a request as a whole. CONNECT_MS is for each address of the host (IPv4 and IPv6 are two already),
 * READ_MS for each wait for the next bytes, and looking the name up is in neither. Mostly it is over after 20 s; a caller
 * must do without that promise.
 */
final class HttpWire implements Wire {

    private static final int CONNECT_MS = 8_000;
    private static final int READ_MS = 12_000;
    private static final int LARGEST_ANSWER = 1024 * 1024;

    /** An https address without a trailing '/', or null: a build without a server. */
    private final String apiUrl;

    HttpWire(String apiUrl) {
        this.apiUrl = apiUrl != null && apiUrl.startsWith("https://") ? apiUrl.replaceAll("/+$", "") : null;
    }

    @Override
    public Reply post(String path, Map<String, Object> body, String bearer) {
        if (apiUrl == null) return Reply.NONE;
        HttpURLConnection connection = null;
        try {
            byte[] bytes = Json.write(body).toString().getBytes(StandardCharsets.UTF_8);
            connection = (HttpURLConnection) new URL(apiUrl + path).openConnection();
            connection.setRequestMethod("POST");
            connection.setConnectTimeout(CONNECT_MS);
            connection.setReadTimeout(READ_MS);
            connection.setInstanceFollowRedirects(false);
            connection.setUseCaches(false);
            connection.setDoOutput(true);
            // Not streamed: Java's own HTTP client gives no body of a 401 then, and the server's reason is in it. The price:
            // a body Android still has it may send again by itself. When a connection breaks after the request went out (not
            // when READ_MS is over) and the host has another address, the same POST goes there, though the first may have been
            // heard. /auth/refresh and /auth/logout bear that; a code spent by the first makes the second a "wrong code".
            // A connection of its own for each request: that a used one had gone dead is the other reason to send it again
            connection.setRequestProperty("Connection", "close");
            connection.setRequestProperty("Content-Type", "application/json");
            connection.setRequestProperty("Accept", "application/json");
            if (bearer != null) connection.setRequestProperty("Authorization", "Bearer " + bearer);
            try (OutputStream out = connection.getOutputStream()) {
                out.write(bytes);
            }
            int status = connection.getResponseCode();
            if (status <= 0) return Reply.NONE;
            return new Reply(status, objectOf(read(status < 400 ? connection.getInputStream() : connection.getErrorStream())), connection.getHeaderField("Retry-After"));
        } catch (IOException | JSONException | RuntimeException e) {
            // Not logged: the text of the exception can carry the address and, in some, the request
            return Reply.NONE;
        } finally {
            if (connection != null) connection.disconnect();
        }
    }

    private static String read(InputStream stream) throws IOException {
        if (stream == null) return "";
        try (InputStream in = stream) {
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] part = new byte[8192];
            for (int n = in.read(part); n >= 0; n = in.read(part)) {
                out.write(part, 0, n);
                if (out.size() > LARGEST_ANSWER) throw new IOException("answer too large");
            }
            return out.toString("UTF-8");
        }
    }

    private static Map<String, Object> objectOf(String text) {
        try {
            return Json.read(new JSONObject(text));
        } catch (JSONException e) {
            return null; // a proxy's HTML page, an empty body
        }
    }
}
