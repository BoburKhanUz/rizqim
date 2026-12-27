import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'src/app.dart';
import 'src/app_config.dart';
import 'src/l10n/l10n.dart';
import 'src/platform/alert_platform.dart';
import 'src/platform/push.dart';
import 'src/services.dart';
import 'src/storage/secure_storage_store.dart';

// The error reporter (the courier app's AppErrorCapture) is not wired here: it moves to rizqim_mobile with step U
// (docs/PHASE8_PLAN.md section 7) and the partner app takes it from there in wave H1, without a copy.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final PartnerServer server = await _server();
  final LanguageController language = LanguageController(
    store: const _PrefsLanguageStore(),
  );
  await language.restore();
  // Off unless this build was given the four FIREBASE_* defines; a failure to start leaves it off. Receiving an
  // alert does not depend on any of this: Kotlin handles it, also with the app closed.
  final PushService push = PushService.fromConfig(
    const PushConfig.fromEnvironment(),
  );
  await push.start();
  runApp(
    PartnerApp(
      themeMode: AppConfig.themeMode,
      services: PartnerServices(
        server: server,
        alerts: const MethodChannelAlertPlatform(),
        push: push,
        language: language,
        buildName: AppConfig.buildName,
        fieldTest: AppConfig.fieldTest,
        serverName: AppConfig.serverName,
      ),
    ),
  );
}

/// The real server when the build names one (`RIZQIM_API_URL`, https only); otherwise the one made up on the phone,
/// which every screen that uses it says out loud.
Future<PartnerServer> _server() async {
  if (!AppConfig.hasServer) return FakePartnerServer();
  final RizqimClient client = RizqimClient(
    baseUrl: AppConfig.apiBaseUrl,
    store: SecureStorageStore(),
    app: AppConfig.app,
    appVersion: AppConfig.fullVersion,
  );
  try {
    // The session comes back from the device (the refresh token is in the Keystore): no new SMS code after a
    // restart
    await client.auth.restore();
  } on Object {
    // An unreadable store is a signed-out app, never a white screen
  }
  return HttpPartnerServer(client);
}

/// The chosen language in plain preferences (nothing secret).
class _PrefsLanguageStore implements LanguageStore {
  const _PrefsLanguageStore();

  static const String _key = 'partner.language';

  @override
  Future<String?> read() async =>
      (await SharedPreferences.getInstance()).getString(_key);

  @override
  Future<void> write(String code) async {
    await (await SharedPreferences.getInstance()).setString(_key, code);
  }
}
