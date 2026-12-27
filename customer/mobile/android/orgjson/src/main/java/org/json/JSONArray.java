package org.json;

import java.util.ArrayList;
import java.util.List;

/** See {@link JSONObject} beside this file. */
public class JSONArray {

    final List<Object> values = new ArrayList<>();

    public JSONArray put(Object value) {
        values.add(value);
        return this;
    }

    public int length() {
        return values.size();
    }

    public Object opt(int index) {
        return index < 0 || index >= values.size() ? null : values.get(index);
    }

    @Override
    public String toString() {
        return JSONObject.text(this);
    }
}
