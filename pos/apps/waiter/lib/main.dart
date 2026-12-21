import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart' show PosErrorApp;
import 'package:pos_ui/pos_ui.dart' show PosErrorCapture;
import 'package:rizqim_api/rizqim_api.dart';

import 'src/app.dart';
import 'src/app_config.dart';
import 'src/services.dart';
import 'src/storage/secure_storage_store.dart';

Future<void> main() => PosErrorCapture.run(
  app: PosErrorApp.waiter,
  release: AppConfig.fullVersion,
  body: (PosErrorCapture capture) => _main(capture),
);

Future<void> _main(PosErrorCapture capture) async {
  WidgetsFlutterBinding.ensureInitialized();
  final RizqimClient client = RizqimClient(
    baseUrl: AppConfig.apiBaseUrl,
    store: SecureStorageStore(),
    app: 'waiter',
    appVersion: AppConfig.fullVersion,
  );
  // As early as possible: failures in the awaits below are queued and sent too
  capture.attach(client);
  // Terminal tokeni qurilmadan qaytariladi: qayta ishga tushganda qayta ulash shart emas
  await client.auth.restore();
  runApp(
    WaiterApp(
      themeMode: AppConfig.themeMode,
      services: WaiterServices(
        client: client,
        realtimeFactory: defaultRealtime,
        lanStore: SecureStorageStore(),
        // M5 S5: the day the "new version" banner was dismissed (a small value, kept like the LAN keys)
        prefsStore: SecureStorageStore(),
      ),
    ),
  );
}
