package uz.rizqim.app;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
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
        String url = call.getString("url");
        if (!OutsideAddress.isAllowed(url)) {
            call.reject("address");
            return;
        }
        try {
            getContext().startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            call.resolve();
        } catch (ActivityNotFoundException e) {
            call.reject("nothing opens it");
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
