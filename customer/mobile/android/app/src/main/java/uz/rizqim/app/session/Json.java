package uz.rizqim.app.session;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.Iterator;
import java.util.List;
import java.util.Map;
import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/** Android's org.json to plain maps and back: the rules (SessionCore) are tested on the JVM, where org.json is a stub. */
final class Json {

    private Json() {}

    static Map<String, Object> read(JSONObject object) {
        Map<String, Object> map = new HashMap<>();
        for (Iterator<String> names = object.keys(); names.hasNext(); ) {
            String name = names.next();
            map.put(name, plain(object.opt(name)));
        }
        return map;
    }

    private static Object plain(Object value) {
        if (value == null || value == JSONObject.NULL) return null;
        if (value instanceof JSONObject) return read((JSONObject) value);
        if (value instanceof JSONArray) {
            List<Object> list = new ArrayList<>();
            JSONArray array = (JSONArray) value;
            for (int i = 0; i < array.length(); i++) list.add(plain(array.opt(i)));
            return list;
        }
        return value;
    }

    static JSONObject write(Map<?, ?> map) throws JSONException {
        return writeInto(new JSONObject(), map);
    }

    static <T extends JSONObject> T writeInto(T target, Map<?, ?> map) throws JSONException {
        for (Map.Entry<?, ?> entry : map.entrySet()) target.put(String.valueOf(entry.getKey()), json(entry.getValue()));
        return target;
    }

    private static Object json(Object value) throws JSONException {
        if (value == null) return JSONObject.NULL;
        if (value instanceof Map) return write((Map<?, ?>) value);
        if (value instanceof List) {
            JSONArray array = new JSONArray();
            for (Object item : (List<?>) value) array.put(json(item));
            return array;
        }
        return value;
    }
}
