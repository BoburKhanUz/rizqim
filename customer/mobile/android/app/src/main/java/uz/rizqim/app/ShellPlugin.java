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
        String url = OutsideAddress.normal(call.getString("url"));
        if (!OutsideAddress.isAllowed(url)) call.reject("address");
        else if (open(Uri.parse(url))) call.resolve();
        else call.reject("nothing opens it");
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
