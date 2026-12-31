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
import java.util.function.Supplier;
import org.json.JSONException;

/** SessionCore for the page (src/platform/app/native/session.ts). The page sends no address and no header. */
@CapacitorPlugin(name = "RizqimSession")
public class SessionPlugin extends Plugin {

    private interface Work {
        Map<String, Object> run();
    }

    // Of the process, not of the activity, which is made anew when the page's process dies (MainActivity): two cores would
    // each spend the one refresh token. What runs meanwhile finishes: an answer with a new pair still reaches the vault.
    private static final ExecutorService requests = Executors.newCachedThreadPool();
    private static SessionCore shared;

    private SessionCore core;

    static synchronized SessionCore ofProcess(Supplier<SessionCore> make) {
        if (shared == null) shared = make.get();
        return shared;
    }

    @Override
    public void load() {
        start(ofProcess(() -> new SessionCore(new HttpWire(getConfig().getString("apiUrl")), KeystoreVault.open(getContext().getApplicationContext()), deviceName(), appVersion())));
    }

    void start(SessionCore core) {
        this.core = core;
    }

    /** Also right after the start. */
    @Override
    protected void handleOnResume() {
        requests.execute(core::resendSignOuts);
    }

    @PluginMethod
    public void verify(PluginCall call) {
        answer(call, () -> core.verify(call.getString("phone", ""), call.getString("code", ""), call.getString("channel")));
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
        // Here, on the one thread that brings the page's calls in their order: who leaves is whoever is signed in now
        Supplier<Map<String, Object>> rest = core.askToLeave();
        answer(call, rest::get);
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
                call.resolve(Json.writeInto(new JSObject(), work.run()));
            } catch (JSONException | RuntimeException e) {
                call.reject("session"); // a bad key of the store, or one the phone cannot open now; never the text of the exception
            }
        });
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
