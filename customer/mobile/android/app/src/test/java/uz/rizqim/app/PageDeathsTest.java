package uz.rizqim.app;

import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class PageDeathsTest {

    private final PageDeaths deaths = new PageDeaths();

    @Test
    public void aPageThatKeepsDyingIsNotStartedForever() {
        assertTrue(deaths.mayStartAgain(1_000));
        assertTrue(deaths.mayStartAgain(5_000));
        assertFalse(deaths.mayStartAgain(9_000));
        assertFalse(deaths.mayStartAgain(60_000)); // opened again by the person, and dead again
    }

    @Test
    public void deathsFarApartAreTheSystemTakingMemory() {
        for (long now = 0; now < 3_600_000; now += 100_000) assertTrue(deaths.mayStartAgain(now));
    }
}
