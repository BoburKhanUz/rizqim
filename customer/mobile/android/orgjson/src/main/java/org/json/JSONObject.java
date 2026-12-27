package org.json;

import java.util.Collection;
import java.util.Iterator;
import java.util.LinkedHashMap;
import java.util.Map;

/**
 * Android's org.json, whose classes in the unit tests' android.jar only throw: as much of it as the shell and Capacitor's
 * JSObject use, with the same results. Without it no test could see the text that goes to the page or to the server.
 */
public class JSONObject {

    public static final Object NULL = new Object() {
        @Override
        public boolean equals(Object other) {
            return other == this || other == null;
        }

        @Override
        public int hashCode() {
            return 0;
        }

        @Override
        public String toString() {
            return "null";
        }
    };

    private final Map<String, Object> values = new LinkedHashMap<>();

    public JSONObject() {}

    public JSONObject(String text) throws JSONException {
        Reader reader = new Reader(text);
        Object value = reader.value();
        if (!(value instanceof JSONObject)) throw new JSONException("not an object");
        values.putAll(((JSONObject) value).values);
    }

    public JSONObject(JSONObject from, String[] names) {
        for (String name : names) if (from.opt(name) != null) values.put(name, from.opt(name));
    }

    public JSONObject put(String name, Object value) throws JSONException {
        if (value == null) values.remove(name);
        else if (name == null) throw new JSONException("no name");
        else if (value instanceof Number && !Double.isFinite(((Number) value).doubleValue())) throw new JSONException("not a number");
        else values.put(name, value);
        return this;
    }

    public JSONObject put(String name, boolean value) throws JSONException {
        return put(name, (Object) value);
    }

    public JSONObject put(String name, int value) throws JSONException {
        return put(name, (Object) value);
    }

    public JSONObject put(String name, long value) throws JSONException {
        return put(name, (Object) value);
    }

    public JSONObject put(String name, double value) throws JSONException {
        return put(name, (Object) value);
    }

    public Object opt(String name) {
        return values.get(name);
    }

    public Object get(String name) throws JSONException {
        Object value = values.get(name);
        if (value == null) throw new JSONException("no " + name);
        return value;
    }

    public String getString(String name) throws JSONException {
        return String.valueOf(get(name));
    }

    public boolean isNull(String name) {
        Object value = values.get(name);
        return value == null || value == NULL;
    }

    public Iterator<String> keys() {
        return values.keySet().iterator();
    }

    @Override
    public String toString() {
        return text(this);
    }

    static String text(Object value) {
        StringBuilder out = new StringBuilder();
        write(out, value);
        return out.toString();
    }

    private static void write(StringBuilder out, Object value) {
        if (value instanceof JSONObject) {
            char before = '{';
            for (Map.Entry<String, Object> entry : ((JSONObject) value).values.entrySet()) {
                out.append(before);
                quote(out, entry.getKey());
                out.append(':');
                write(out, entry.getValue());
                before = ',';
            }
            out.append(before == '{' ? "{}" : "}");
        } else if (value instanceof JSONArray) {
            char before = '[';
            for (Object item : ((JSONArray) value).values) {
                out.append(before);
                write(out, item);
                before = ',';
            }
            out.append(before == '[' ? "[]" : "]");
        } else if (value == null || value == NULL || value instanceof Boolean || value instanceof Number) {
            out.append(value);
        } else {
            // As on the phone: a map or a list handed over as it is becomes its Java text, not JSON
            if (value instanceof Map || value instanceof Collection) throw new IllegalStateException("not turned into JSON: " + value.getClass());
            quote(out, value.toString());
        }
    }

    private static void quote(StringBuilder out, String text) {
        out.append('"');
        for (char c : text.toCharArray()) {
            if (c == '"' || c == '\\' || c == '/') out.append('\\').append(c);
            else if (c == '\n') out.append("\\n");
            else if (c < 0x20) out.append(String.format("\\u%04x", (int) c));
            else out.append(c);
        }
        out.append('"');
    }

    private static final class Reader {

        private final String text;
        private int at;

        Reader(String text) {
            this.text = text;
        }

        private char next() throws JSONException {
            while (at < text.length() && Character.isWhitespace(text.charAt(at))) at++;
            if (at >= text.length()) throw new JSONException("ends too early");
            return text.charAt(at);
        }

        private void expect(char wanted) throws JSONException {
            if (next() != wanted) throw new JSONException("no " + wanted + " at " + at);
            at++;
        }

        Object value() throws JSONException {
            char first = next();
            if (first == '{') {
                at++;
                JSONObject object = new JSONObject();
                while (next() != '}') {
                    String name = string();
                    expect(':');
                    object.values.put(name, value());
                    if (next() != '}') expect(',');
                }
                at++;
                return object;
            }
            if (first == '[') {
                at++;
                JSONArray array = new JSONArray();
                while (next() != ']') {
                    array.put(value());
                    if (next() != ']') expect(',');
                }
                at++;
                return array;
            }
            if (first == '"') return string();
            int from = at;
            while (at < text.length() && ",]}:\"{[ \n\r\t".indexOf(text.charAt(at)) < 0) at++;
            String word = text.substring(from, at);
            if (word.equals("null")) return NULL;
            if (word.equals("true") || word.equals("false")) return Boolean.valueOf(word);
            try {
                if (word.indexOf('.') >= 0 || word.indexOf('e') >= 0 || word.indexOf('E') >= 0) return Double.valueOf(word);
                long number = Long.parseLong(word);
                if (number == (int) number) return (int) number;
                return number;
            } catch (NumberFormatException e) {
                throw new JSONException("not JSON: " + word);
            }
        }

        private String string() throws JSONException {
            expect('"');
            StringBuilder out = new StringBuilder();
            while (true) {
                if (at >= text.length()) throw new JSONException("ends too early");
                char c = text.charAt(at++);
                if (c == '"') return out.toString();
                if (c != '\\') {
                    out.append(c);
                    continue;
                }
                char escaped = text.charAt(at++);
                if (escaped == 'u') {
                    out.append((char) Integer.parseInt(text.substring(at, at + 4), 16));
                    at += 4;
                } else {
                    int known = "nrtbf".indexOf(escaped);
                    out.append(known < 0 ? escaped : "\n\r\t\b\f".charAt(known));
                }
            }
        }
    }
}
