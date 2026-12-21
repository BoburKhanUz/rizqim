import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart' show PosErrorApp;
import 'package:pos_ui/pos_ui.dart' show PosErrorCapture;
import 'package:rizqim_api/rizqim_api.dart';

import 'src/app.dart';
import 'src/app_config.dart';
import 'src/secure_storage_store.dart';
import 'src/settings/display_settings.dart';
import 'src/sound/ready_sound.dart';

Future<void> main() => PosErrorCapture.run(
  app: PosErrorApp.customerDisplay,
  release: AppConfig.fullVersion,
  body: (PosErrorCapture capture) => _main(capture),
);

Future<void> _main(PosErrorCapture capture) async {
  WidgetsFlutterBinding.ensureInitialized();
  final RizqimClient client = RizqimClient(
    baseUrl: AppConfig.apiBaseUrl,
    store: SecureStorageStore(),
    app: 'customer_display',
    appVersion: AppConfig.fullVersion,
  );
  // As early as possible: failures in the awaits below are queued and sent too
  capture.attach(client);
  final DisplaySettingsController settings = DisplaySettingsController(
    PrefsSettingsStore(),
  );
  // Terminal tokeni qurilmadan qaytariladi: qayta ishga tushganda qayta ulash shart emas
  await Future.wait(<Future<void>>[client.auth.restore(), settings.load()]);
  runApp(
    DisplayApp(
      services: DisplayServices(
        client: client,
        settings: settings,
        sound: AssetReadySound(),
        realtimeFactory: defaultRealtime,
        lanStore: SecureStorageStore(),
      ),
    ),
  );
}
