package uz.rizqim.courier.device

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class DeviceRulesTest {
    @Test
    fun ringIsNeverEndlessAndNeverShorterThanASecond() {
        assertEquals(DeviceRules.RING_MIN_MS, DeviceRules.ringLimit(0))
        assertEquals(DeviceRules.RING_MIN_MS, DeviceRules.ringLimit(-5))
        assertEquals(180_000L, DeviceRules.ringLimit(180_000))
        assertEquals(DeviceRules.RING_MAX_MS, DeviceRules.ringLimit(Long.MAX_VALUE))
        assertTrue(DeviceRules.RING_DEFAULT_MS in DeviceRules.RING_MIN_MS..DeviceRules.RING_MAX_MS)
    }

    @Test
    fun noRingDuringACall() {
        // AudioManager.MODE_NORMAL = 0, MODE_RINGTONE = 1, MODE_IN_CALL = 2, MODE_IN_COMMUNICATION = 3,
        // MODE_CALL_SCREENING = 4
        assertFalse(DeviceRules.inCall(0))
        assertTrue(DeviceRules.inCall(1))
        assertTrue(DeviceRules.inCall(2))
        assertTrue(DeviceRules.inCall(3))
        assertFalse(DeviceRules.inCall(4))
        assertFalse(DeviceRules.inCall(-2))
    }

    @Test
    fun autostartPagesOfTheMakersThatHaveOne() {
        for (maker in listOf("Xiaomi", "Redmi", "POCO", "TECNO", "INFINIX", "HUAWEI", " Honor ")) {
            assertTrue(maker, DeviceRules.autostartPages(maker).isNotEmpty())
        }
        for (maker in listOf("samsung", "Google", "")) assertTrue(maker, DeviceRules.autostartPages(maker).isEmpty())
        // an explicit page of the maker's package, nothing that another app could answer
        for ((app, page) in DeviceRules.autostartPages("huawei")) assertTrue(page.startsWith(app))
    }

    @Test
    fun onlyAnIdOpensAChannelPage() {
        assertTrue(DeviceRules.channelIdAllowed("courier_offers_v1"))
        assertTrue(DeviceRules.channelIdAllowed("orders"))
        assertFalse(DeviceRules.channelIdAllowed(null))
        assertFalse(DeviceRules.channelIdAllowed(""))
        assertFalse(DeviceRules.channelIdAllowed("Orders"))
        assertFalse(DeviceRules.channelIdAllowed("a b"))
        assertFalse(DeviceRules.channelIdAllowed("../x"))
        assertFalse(DeviceRules.channelIdAllowed("a".repeat(65)))
    }
}
