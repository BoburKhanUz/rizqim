package uz.rizqim.app;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.os.Bundle;
import android.os.SystemClock;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.WebView;
import androidx.activity.EdgeToEdge;
import androidx.core.content.ContextCompat;
import androidx.core.splashscreen.SplashScreen;
import com.getcapacitor.BridgeActivity;
import com.getcapacitor.WebViewListener;
import uz.rizqim.app.session.SessionPlugin;

public class MainActivity extends BridgeActivity {

    /** The start screen never waits longer than this for the page. */
    private static final long SPLASH_LIMIT_MS = 2_000;
    /** The system's own large-text setting is followed up to here; beyond it the page's rows break. */
    private static final float LARGEST_TEXT = 1.3f;

    /** Of the process: it outlives the activity that starts again. */
    private static final PageDeaths pageDeaths = new PageDeaths();

    private volatile boolean pageReady;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // Before super.onCreate, as the library asks
        SplashScreen splash = SplashScreen.installSplashScreen(this);
        long started = SystemClock.uptimeMillis();
        splash.setKeepOnScreenCondition(() -> !pageReady && SystemClock.uptimeMillis() - started < SPLASH_LIMIT_MS);

        registerPlugin(ShellPlugin.class);
        registerPlugin(SessionPlugin.class);
        // An instance: Capacitor registers those last, so it takes the place of the library's own "Browser"
        bridgeBuilder.addPluginInstance(new PaymentTabPlugin());
        bridgeBuilder.addWebViewListener(new WebViewListener() {
            // The system takes the page's process first when memory runs out: start the page again instead of crashing. One
            // that keeps dying closes the app: the person can open it again, a loop they could not leave.
            @Override
            public boolean onRenderProcessGone(WebView view, RenderProcessGoneDetail detail) {
                if (pageDeaths.mayStartAgain(SystemClock.elapsedRealtime())) recreate();
                else finishAndRemoveTask();
                return true;
            }
        });
        super.onCreate(savedInstanceState);
        // Edge to edge on every Android version (forced by the system from Android 15 on)
        EdgeToEdge.enable(this);
        createOrdersChannel();

        if (getBridge() == null) {
            pageReady = true; // no WebView at all: Capacitor's own message is on the screen
            return;
        }
        WebView page = getBridge().getWebView();
        page.setBackgroundColor(ContextCompat.getColor(this, R.color.page));
        page.getSettings().setTextZoom(Math.round(100 * Math.min(getResources().getConfiguration().fontScale, LARGEST_TEXT)));
    }

    /** The one channel the server names (docs/PUSH.md). At every start: a changed system language renames it. */
    private void createOrdersChannel() {
        NotificationChannel channel = new NotificationChannel(getString(R.string.orders_channel_id), getString(R.string.orders_channel_name), NotificationManager.IMPORTANCE_HIGH);
        channel.setDescription(getString(R.string.orders_channel_description));
        getSystemService(NotificationManager.class).createNotificationChannel(channel);
    }

    /** The page has drawn its first screen: the start screen may go. */
    void onPageReady() {
        pageReady = true;
    }
}
