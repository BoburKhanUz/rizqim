package uz.rizqim.app.session;

import android.content.pm.PackageManager;
import android.os.Build;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.util.Collections;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONException;

/** SessionCore for the page (src/platform/app/native/session.ts). The page sends no address and no header. */
@CapacitorPlugin(name = "RizqimSession")
public class SessionPlugin extends Plugin {

    private interface Work {
        Map<String, Object> run();
    }

    private final ExecutorService requests = Executors.newCachedThreadPool();
    private SessionCore core;

    @Override
    public void load() {
        start(new SessionCore(new HttpWire(getConfig().getString("apiUrl")), new KeystoreVault(getContext().getApplicationContext()), deviceName(), appVersion()));
    }

    void start(SessionCore core) {
        this.core = core;
        requests.execute(core::resendSignOuts);
    }

    @Override
    protected void handleOnDestroy() {
        // What runs may finish: an answer with a new pair must still reach the vault
        requests.shutdown();
    }

    @PluginMethod
    public void verify(PluginCall call) {
        answer(call, () -> core.verify(call.getString("phone", ""), call.getString("code", "")));
    }

    @PluginMethod
    public void selectAccount(PluginCall call) {
        answer(call, () -> core.selectAccount(call.getString("selection_token", ""), call.getString("ref", "")));
    }

    @PluginMethod
    public void approval(PluginCall call) {
        answer(call, () -> core.approval(call.getString("approval_token", "")));
    }

    @PluginMethod
    public void decline(PluginCall call) {
        answer(call, () -> core.decline(call.getString("approval_token", "")));
    }

    @PluginMethod
    public void claim(PluginCall call) {
        answer(call, () -> core.claim(call.getString("claim_token", ""), call.getString("answer", "")));
    }

    @PluginMethod
    public void current(PluginCall call) {
        answer(call, () -> Collections.singletonMap("session", core.current()));
    }

    @PluginMethod
    public void refresh(PluginCall call) {
        answer(call, core::refresh);
    }

    @PluginMethod
    public void signOut(PluginCall call) {
        answer(call, core::signOut);
    }

    @PluginMethod
    public void device(PluginCall call) {
        answer(call, core::device);
    }

    @PluginMethod
    public void storeGet(PluginCall call) {
        answer(call, () -> Collections.singletonMap("value", core.storeGet(call.getString("key", ""))));
    }

    @PluginMethod
    public void storeSet(PluginCall call) {
        answer(call, () -> {
            core.storeSet(call.getString("key", ""), call.getString("value", ""));
            return Collections.emptyMap();
        });
    }

    @PluginMethod
    public void storeRemove(PluginCall call) {
        answer(call, () -> {
            core.storeRemove(call.getString("key", ""));
            return Collections.emptyMap();
        });
    }

    private void answer(PluginCall call, Work work) {
        requests.execute(() -> {
            try {
                give(call, work.run());
            } catch (JSONException | RuntimeException e) {
                call.reject("session"); // a bad key or value of the store; never the text of the exception
            }
        });
    }

    /** The one way from here to the page (SessionPluginTest listens at it). */
    void give(PluginCall call, Map<String, Object> answer) throws JSONException {
        call.resolve(Json.writeInto(new JSObject(), answer));
    }

    private static String deviceName() {
        String maker = Build.MANUFACTURER == null ? "" : Build.MANUFACTURER.trim();
        String model = Build.MODEL == null ? "" : Build.MODEL.trim();
        String name = model.toLowerCase(java.util.Locale.ROOT).startsWith(maker.toLowerCase(java.util.Locale.ROOT)) ? model : maker + " " + model;
        name = name.trim();
        return name.isEmpty() ? "Android" : name.substring(0, Math.min(name.length(), 100));
    }

    private String appVersion() {
        try {
            String version = getContext().getPackageManager().getPackageInfo(getContext().getPackageName(), 0).versionName;
            return version == null ? "0.0.0" : version;
        } catch (PackageManager.NameNotFoundException e) {
            return "0.0.0";
        }
    }
}
