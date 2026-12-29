package uz.rizqim.courier

import android.content.SharedPreferences
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder
import uz.rizqim.courier.track.BufferFile
import uz.rizqim.courier.track.TrackPoint
import java.io.File

/** The end of the tracking, by whatever path, leaves neither the token nor a place on the phone. */
class TrackerPrefsTest {
    @get:Rule
    val folder = TemporaryFolder()

    private val prefs = FakePrefs()
    private lateinit var file: File
    private lateinit var buffer: BufferFile
    private val now = System.currentTimeMillis()

    @Before
    fun setUp() {
        file = File(folder.root, "track/buffer.txt")
        buffer = BufferFile(file)
    }

    private fun tracked(startedAt: Long, mode: String = TrackerConfig.MODE_INGEST) {
        TrackerPrefs.save(prefs, TrackerConfig(mode, "https://api.example.com/locations", "t", activeDelivery = true, trackIdle = true, startedAt = startedAt))
        assertTrue(buffer.append(TrackPoint(t = startedAt, at = 1L, lat = 41.299511, lng = 69.240112, acc = 9f)))
    }

    @Test
    fun `a tracking that goes on keeps its points`() {
        tracked(now)
        assertNotNull(TrackerPrefs.load(prefs, buffer))
        assertTrue(file.exists())
    }

    @Test
    fun `a token that ran out takes the points with it`() {
        // The service was killed with points in the file, and the app is opened a day later: nobody asks for a stop then
        for (mode in listOf(TrackerConfig.MODE_INGEST, TrackerConfig.MODE_TEST)) {
            tracked(now - 25 * 3600_000L, mode)
            assertNull(TrackerPrefs.load(prefs, buffer))
            assertFalse(mode, file.exists())
            assertEquals(mapOf<String, Any?>("last_stop" to "expired"), prefs.values)
        }
    }

    @Test
    fun `a start the system refused leaves nothing of the run before`() {
        tracked(now)
        TrackerPrefs.clear(prefs, buffer, "refused")
        assertFalse(file.exists())
        assertEquals(mapOf<String, Any?>("last_stop" to "refused"), prefs.values)
    }

    private class FakePrefs : SharedPreferences, SharedPreferences.Editor {
        val values = HashMap<String, Any?>()

        override fun getAll(): MutableMap<String, *> = values
        override fun contains(key: String?) = values.containsKey(key)
        override fun getString(key: String?, defValue: String?) = values[key] as String? ?: defValue
        override fun getStringSet(key: String?, defValues: MutableSet<String>?): MutableSet<String>? = defValues
        override fun getInt(key: String?, defValue: Int) = values[key] as Int? ?: defValue
        override fun getLong(key: String?, defValue: Long) = values[key] as Long? ?: defValue
        override fun getFloat(key: String?, defValue: Float) = values[key] as Float? ?: defValue
        override fun getBoolean(key: String?, defValue: Boolean) = values[key] as Boolean? ?: defValue
        override fun registerOnSharedPreferenceChangeListener(listener: SharedPreferences.OnSharedPreferenceChangeListener?) = Unit
        override fun unregisterOnSharedPreferenceChangeListener(listener: SharedPreferences.OnSharedPreferenceChangeListener?) = Unit
        override fun edit(): SharedPreferences.Editor = this

        private fun put(key: String?, value: Any?): SharedPreferences.Editor = apply { values[key!!] = value }

        override fun putString(key: String?, value: String?) = put(key, value)
        override fun putStringSet(key: String?, value: MutableSet<String>?) = put(key, value)
        override fun putInt(key: String?, value: Int) = put(key, value)
        override fun putLong(key: String?, value: Long) = put(key, value)
        override fun putFloat(key: String?, value: Float) = put(key, value)
        override fun putBoolean(key: String?, value: Boolean) = put(key, value)
        override fun remove(key: String?): SharedPreferences.Editor = apply { values.remove(key) }
        override fun clear(): SharedPreferences.Editor = apply { values.clear() }
        override fun commit() = true
        override fun apply() = Unit
    }
}
