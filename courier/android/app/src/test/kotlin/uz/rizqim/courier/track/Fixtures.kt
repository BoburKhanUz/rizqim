package uz.rizqim.courier.track

import org.json.JSONObject
import java.io.File

/** The frozen contract (`packages/api-spec/fixtures/courier`), found from wherever the tests run. */
object Fixtures {
    fun json(name: String): JSONObject {
        var dir: File? = File("").absoluteFile
        while (dir != null) {
            val file = File(dir, "packages/api-spec/fixtures/courier/$name.json")
            if (file.exists()) return JSONObject(file.readText())
            dir = dir.parentFile
        }
        throw AssertionError("no fixture $name")
    }
}
