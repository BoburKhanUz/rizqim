package uz.rizqim.app.session;

import java.util.Map;

/** One POST to the server. Never throws: no answer is {@link Reply#NONE}. */
interface Wire {
    Reply post(String path, Map<String, Object> body, String bearer);

    final class Reply {

        static final Reply NONE = new Reply(0, null, null);

        /** HTTP status; 0: no answer. */
        final int status;
        /** The JSON object of the body; null: none, or not an object. */
        final Map<String, Object> body;
        /** The Retry-After header as it came. */
        final String retryAfter;

        Reply(int status, Map<String, Object> body, String retryAfter) {
            this.status = status;
            this.body = body;
            this.retryAfter = retryAfter;
        }
    }
}
