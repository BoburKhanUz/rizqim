package uz.rizqim.customer.spike;

import android.app.ActivityManager;
import android.content.Context;
import android.content.pm.PackageInfo;
import android.os.Build;
import android.os.Debug;
import android.os.Handler;
import android.os.Looper;
import android.os.Process;
import android.os.SystemClock;
import android.provider.Settings;
import android.util.DisplayMetrics;
import android.view.View;
import android.webkit.WebView;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

/**
 * What the test page cannot learn from inside the WebView: the numbers of the device, the system's own insets, the
 * time since the process started, and a way to end the process (the "kill and reopen" probes). It decides nothing:
 * every verdict is taken in www/spike/core.js, which the tests cover.
 */
@CapacitorPlugin(name = "SpikeDevice")
public class SpikeDevicePlugin extends Plugin {

    @PluginMethod
    public void info(PluginCall call) {
        getActivity().runOnUiThread(() -> {
            try {
                call.resolve(collect());
            } catch (RuntimeException e) {
                call.reject("info failed: " + e.getMessage());
            }
        });
    }

    /** Milliseconds since this process was started by the system: the clock of the cold start measurement. */
    @PluginMethod
    public void sinceProcessStart(PluginCall call) {
        JSObject result = new JSObject();
        result.put("ms", SystemClock.elapsedRealtime() - Process.getStartElapsedRealtime());
        call.resolve(result);
    }

    /** Memory of this process only. The WebView renderer is another process: adb is needed for that one. */
    @PluginMethod
    public void memory(PluginCall call) {
        Debug.MemoryInfo memory = new Debug.MemoryInfo();
        Debug.getMemoryInfo(memory);
        JSObject result = new JSObject();
        result.put("appProcessPssKb", memory.getTotalPss());
        call.resolve(result);
    }

    /**
     * Removes the task and ends the process, so that the next tap on the icon is a cold start. The answer is sent
     * first; the page has already saved what it needs.
     */
    @PluginMethod
    public void kill(PluginCall call) {
        int delayMs = call.getInt("delayMs", 300);
        call.resolve();
        new Handler(Looper.getMainLooper()).postDelayed(
            () -> {
                getActivity().finishAndRemoveTask();
                new Handler(Looper.getMainLooper()).postDelayed(() -> Process.killProcess(Process.myPid()), 200);
            },
            Math.max(0, delayMs)
        );
    }

    private JSObject collect() {
        Context context = getContext();
        JSObject result = new JSObject();

        result.put("sdkInt", Build.VERSION.SDK_INT);
        result.put("release", Build.VERSION.RELEASE);
        result.put("manufacturer", Build.MANUFACTURER);
        result.put("model", Build.MODEL);
        result.put("targetSdk", context.getApplicationInfo().targetSdkVersion);

        ActivityManager activityManager = (ActivityManager) context.getSystemService(Context.ACTIVITY_SERVICE);
        ActivityManager.MemoryInfo memory = new ActivityManager.MemoryInfo();
        activityManager.getMemoryInfo(memory);
        result.put("totalRamMb", memory.totalMem / (1024 * 1024));
        result.put("lowRam", activityManager.isLowRamDevice());
        result.put("cores", Runtime.getRuntime().availableProcessors());

        PackageInfo webView = WebView.getCurrentWebViewPackage();
        result.put("webViewPackage", webView == null ? null : webView.packageName);
        result.put("webViewVersion", webView == null ? null : webView.versionName);

        DisplayMetrics metrics = context.getResources().getDisplayMetrics();
        result.put("density", metrics.density);
        result.put("fontScale", context.getResources().getConfiguration().fontScale);
        // 0 three buttons, 1 two buttons, 2 gestures; -1 when the phone does not say
        result.put("navigationMode", Settings.Secure.getInt(context.getContentResolver(), "navigation_mode", -1));

        View web = getBridge().getWebView();
        View root = getActivity().getWindow().getDecorView();
        int[] position = new int[2];
        web.getLocationInWindow(position);
        result.put("windowWidthPx", root.getWidth());
        result.put("windowHeightPx", root.getHeight());
        result.put("webViewLeftPx", position[0]);
        result.put("webViewTopPx", position[1]);
        result.put("webViewWidthPx", web.getWidth());
        result.put("webViewHeightPx", web.getHeight());

        WindowInsetsCompat insets = ViewCompat.getRootWindowInsets(root);
        if (insets != null) {
            result.put("systemBars", sides(insets.getInsets(WindowInsetsCompat.Type.systemBars())));
            result.put("cutout", sides(insets.getInsets(WindowInsetsCompat.Type.displayCutout())));
            result.put("gestures", sides(insets.getInsets(WindowInsetsCompat.Type.systemGestures())));
            result.put("ime", sides(insets.getInsets(WindowInsetsCompat.Type.ime())));
        }

        result.put("sinceProcessStartMs", SystemClock.elapsedRealtime() - Process.getStartElapsedRealtime());
        return result;
    }

    private static JSObject sides(Insets insets) {
        JSObject result = new JSObject();
        result.put("top", insets.top);
        result.put("right", insets.right);
        result.put("bottom", insets.bottom);
        result.put("left", insets.left);
        return result;
    }
}
