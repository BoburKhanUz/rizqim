package uz.rizqim.app;

import com.capacitorjs.plugins.browser.BrowserPlugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

/** Capacitor's Browser, registered in its place: the tab opens web pages only, where Browser itself opens any address. */
@CapacitorPlugin(name = "Browser")
public class PaymentTabPlugin extends BrowserPlugin {

    @Override
    @PluginMethod
    public void open(PluginCall call) {
        if (OutsideAddress.isWebPage(call.getString("url"))) super.open(call);
        else call.reject("address");
    }
}
