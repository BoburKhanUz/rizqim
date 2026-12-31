package uz.rizqim.app;

import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.ClipDescription;
import android.content.ClipboardManager;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.view.View;
import android.view.ViewTreeObserver;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

/** The small things of the shell itself that no Capacitor plugin covers (src/platform/app/native/bridge.ts). */
@CapacitorPlugin(name = "RizqimShell")
public class ShellPlugin extends Plugin {

    /** `push`: this package was built with Firebase's values and the phone has Google's services. */
    @PluginMethod
    public void info(PluginCall call) {
        call.resolve(new JSObject().put("push", BuildConfig.PUSH && hasGoogleServices()));
    }

    /** The page has drawn its first screen. */
    @PluginMethod
    public void ready(PluginCall call) {
        ((MainActivity) getActivity()).onPageReady();
        call.resolve();
    }

    @PluginMethod
    public void openExternal(PluginCall call) {
        String url = OutsideAddress.normal(call.getString("url"));
        if (!OutsideAddress.isAllowed(url)) call.reject("address");
        else if (open(Uri.parse(url))) call.resolve();
        else call.reject("nothing opens it");
    }

    /** The text copied after `after` (epoch ms) and when it was: for the code the sign-in bot sent. {}: there is none. */
    @PluginMethod
    public void copiedText(PluginCall call) {
        Long after = call.getLong("after");
        if (after == null) {
            call.reject("after");
            return;
        }
        whenInFront(() -> {
            CopiedText copied = null;
            try {
                copied = CopiedText.newerThan(after, clipboard());
            } catch (RuntimeException e) {
                // Some makers' clipboards refuse in their own ways: the person types the code
            }
            JSObject answer = new JSObject();
            if (copied != null) answer.put("text", copied.text).put("at", copied.copiedAt);
            call.resolve(answer);
        });
    }

    /** Android 10+ shows the clipboard only to the window with the focus, which comes a moment after onResume. */
    void whenInFront(Runnable work) {
        getActivity().runOnUiThread(() -> {
            View window = getActivity().getWindow().getDecorView();
            if (window.hasWindowFocus()) {
                work.run();
                return;
            }
            window.getViewTreeObserver().addOnWindowFocusChangeListener(new ViewTreeObserver.OnWindowFocusChangeListener() {
                @Override
                public void onWindowFocusChanged(boolean hasFocus) {
                    if (!hasFocus) return;
                    window.getViewTreeObserver().removeOnWindowFocusChangeListener(this);
                    work.run();
                }
            });
        });
    }

    CopiedText.Board clipboard() {
        ClipboardManager manager = getContext().getSystemService(ClipboardManager.class);
        ClipDescription about = manager.getPrimaryClipDescription();
        return new CopiedText.Board() {
            @Override
            public boolean holdsText() {
                return about != null && about.hasMimeType("text/*");
            }

            @Override
            public long copiedAt() {
                return about.getTimestamp();
            }

            @Override
            public CharSequence read() {
                ClipData clip = manager.getPrimaryClip();
                // Not coerceToText: that would open whatever address the clip names
                return clip == null || clip.getItemCount() == 0 ? null : clip.getItemAt(0).getText();
            }
        };
    }

    /**
     * The page leaving by itself. Capacitor asks here first, and would otherwise hand any address at all to the phone
     * (Bridge.launchIntent). true: the page does not go there.
     */
    @Override
    public Boolean shouldOverrideLoad(Uri url) {
        String app = getBridge().getScheme() + "://" + getBridge().getHost();
        OutsideAddress.Way way = OutsideAddress.wayOf(url.toString(), app);
        if (way == OutsideAddress.Way.OUT) open(Uri.parse(OutsideAddress.normal(url.toString())));
        return way != OutsideAddress.Way.HERE;
    }

    private boolean open(Uri url) {
        try {
            getContext().startActivity(new Intent(Intent.ACTION_VIEW, url).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            return true;
        } catch (ActivityNotFoundException e) {
            return false;
        }
    }

    private boolean hasGoogleServices() {
        try {
            return getContext().getPackageManager().getApplicationInfo("com.google.android.gms", 0).enabled;
        } catch (PackageManager.NameNotFoundException e) {
            return false;
        }
    }
}
