package uz.rizqim.app;

import java.util.ArrayDeque;
import java.util.Deque;

/** How often the page's process died lately: once is the system taking memory, again and again is a page that cannot run. */
final class PageDeaths {

    private static final int MOST = 3;
    private static final long WITHIN_MS = 2 * 60_000;

    private final Deque<Long> times = new ArrayDeque<>();

    /** Counts one more; false: starting the page again would only go round in a circle. */
    synchronized boolean mayStartAgain(long nowMs) {
        times.addLast(nowMs);
        while (nowMs - times.peekFirst() > WITHIN_MS) times.removeFirst();
        return times.size() < MOST;
    }
}
