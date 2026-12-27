import 'dart:io';

import 'package:courier_data/courier_data.dart' hide NamedRef;
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/storage/courier_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

/// The store as `main()` opens it: real files, the app's own folder.
void main() {
  final TestWidgetsFlutterBinding binding =
      TestWidgetsFlutterBinding.ensureInitialized();
  const MethodChannel paths = MethodChannel('plugins.flutter.io/path_provider');
  late Directory phone;

  setUp(() {
    SharedPreferences.setMockInitialValues(<String, Object>{});
    phone = Directory.systemTemp.createTempSync('courier_storage');
    binding.defaultBinaryMessenger.setMockMethodCallHandler(
      paths,
      (MethodCall call) async => call.method == 'getApplicationSupportDirectory'
          ? '${phone.path}/files'
          : fail('the journal must not be in ${call.method}'),
    );
  });
  tearDown(() {
    binding.defaultBinaryMessenger.setMockMethodCallHandler(paths, null);
    phone.deleteSync(recursive: true);
  });

  test('an action pressed offline is there after the app was killed', () async {
    final PhoneWorld w = PhoneWorld()..openShift();
    final String uuid = w.server.addDelivery().uuid;
    await w.giveToken();
    await w.services.auth.restore();
    Future<CourierStore> open() => openCourierStore(
      client: w.services.client,
      deviceUuid: () => '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a01',
    );

    final CourierStore first = await open();
    await first.signIn();
    w.server.offline = true;
    final QueuedAction action = await first.pickedUp(uuid);
    await first.dispose();
    expect(Directory('${phone.path}/files/courier').listSync(), isNotEmpty);

    final CourierStore second = await open();
    expect(await second.restore(), isTrue);
    expect(second.pendingActions.single.opId, action.opId);
    await second.dispose();
    await w.kill();
  });
}
