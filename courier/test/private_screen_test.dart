import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/device_settings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('no screenshots from the order to the hand-over and back', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
    await work(tester, w);
    expect(device(w).secureCalls, isEmpty);
    await tapKey(tester, 'orders-tile-${d.uuid}');
    expect(device(w).secureCalls, <bool>[true]);
    // The question above the order: one private screen on top of another
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'confirm-no');
    expect(device(w).secureCalls, <bool>[true]);
    tester.state<NavigatorState>(find.byType(Navigator).first).pop();
    await settle(tester);
    expect(device(w).secureCalls, <bool>[true, false]);
    await closeApp(tester, w);
  });

  testWidgets('thrown out in the middle: the sign-in is an ordinary screen', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await openFromList(tester, w, w.server.addDelivery());
    expect(device(w).secured, isTrue);
    w.server.killRefresh();
    await reread(tester, w);
    expect(byKey('login-phone'), findsOneWidget);
    expect(device(w).secured, isFalse);
    await closeApp(tester, w);
  });

  test('the phone is told over the channel of DeviceChannel.kt', () async {
    TestWidgetsFlutterBinding.ensureInitialized();
    final List<MethodCall> calls = <MethodCall>[];
    const MethodChannel channel = MethodChannel(CourierPlatform.deviceChannel);
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, (MethodCall c) async {
          calls.add(c);
          return null;
        });
    final MethodChannelDevice device = MethodChannelDevice(
      CourierPlatform.deviceChannel,
    );
    await device.secureScreen(on: true);
    await device.secureScreen(on: false);
    expect(calls.map((MethodCall c) => c.method).toSet(), <String>{
      'secureScreen',
    });
    expect(
      calls.map((MethodCall c) => (c.arguments as Map<Object?, Object?>)['on']),
      <bool>[true, false],
    );
  });
}
