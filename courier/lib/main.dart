import 'package:flutter/material.dart';
import 'package:courier_data/courier_data.dart';
import 'package:rizqim_api/rizqim_api.dart' hide NamedRef;
import 'package:shared_preferences/shared_preferences.dart';

import 'src/app.dart';
import 'src/app_config.dart';
import 'src/errors/error_capture.dart';
import 'src/l10n/l10n.dart';
import 'src/platform/courier_platform.dart';
import 'src/platform/location_tracker.dart';
import 'src/platform/permissions.dart';
import 'src/platform/push.dart';
import 'src/services.dart';
import 'src/storage/courier_storage.dart';
import 'src/storage/secure_storage_store.dart';

Future<void> main() => AppErrorCapture.run(
  app: CourierErrorApp.courier,
  release: AppConfig.fullVersion,
  body: (AppErrorCapture capture) => _main(capture),
);

Future<void> _main(AppErrorCapture capture) async {
  WidgetsFlutterBinding.ensureInitialized();
  final SecureStorageStore secure = SecureStorageStore();
  final RizqimClient client = RizqimClient(
    baseUrl: AppConfig.apiBaseUrl,
    store: secure,
    app: AppConfig.app,
    appVersion: AppConfig.fullVersion,
  );
  // As early as possible: failures in the awaits below are queued and sent too
  capture.attach(client);
  // The courier's session comes back from the device: no new SMS code after a restart
  await client.auth.restore();
  final LanguageController language = LanguageController(
    store: const _PrefsLanguageStore(),
  );
  await language.restore();
  // Off unless this build was given the four FIREBASE_* defines; a failure to start leaves it off
  final PushService push = PushService.fromConfig(
    const PushConfig.fromEnvironment(),
  );
  await push.start();
  final CourierServices services = CourierServices(
    client: client,
    tracker: const MethodChannelLocationTracker(),
    permissions: const DevicePermissions(),
    push: push,
    language: language,
    memory: secure,
    // Opened by the shell: a phone that cannot open the journal gets a screen that says so
    openStore: (String Function() deviceUuid) => openCourierStore(
      client: client,
      deviceUuid: deviceUuid,
      onProblem: (CourierProblem problem) =>
          capture.reporter.report(problem, null),
    ),
    onError: capture.reporter.report,
  );
  runApp(CourierApp(themeMode: AppConfig.themeMode, services: services));
  // Now, not at the first screen that needs the phone: the push token goes out and a tap that started the app is read
  PlatformScope.forServices(services);
}

/// The chosen language in plain preferences (nothing secret).
class _PrefsLanguageStore implements LanguageStore {
  const _PrefsLanguageStore();

  static const String _key = 'courier.language';

  @override
  Future<String?> read() async =>
      (await SharedPreferences.getInstance()).getString(_key);

  @override
  Future<void> write(String code) async {
    await (await SharedPreferences.getInstance()).setString(_key, code);
  }
}
