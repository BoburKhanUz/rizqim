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
        String url = call.getString("url");
        if (!OutsideAddress.isWebPage(url)) {
            call.reject("address");
            return;
        }
        call.getData().put("url", OutsideAddress.normal(url));
        super.open(call);
    }
}
