import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';

/// The Dart end of the channel: what the Kotlin side sends is read as it is written there (`AlertChannel.kt`), and a
/// phone that does not answer breaks nothing.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const MethodChannel channel = MethodChannel('uz.rizqim.partner/alert');
  final List<MethodCall> calls = <MethodCall>[];

  void answer(Object? Function(MethodCall)? handler) =>
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
          .setMockMethodCallHandler(
            channel,
            handler == null
                ? null
                : (MethodCall c) async {
                    calls.add(c);
                    return handler(c);
                  },
          );
  AlertEvent? alert(Map<Object?, Object?> value) =>
      MethodChannelAlertPlatform.eventOf('alert', value);

  setUp(calls.clear);
  tearDown(() => answer(null));

  test('events of the phone', () {
    final RingingAlert a =
        (alert(<Object?, Object?>{
                  'event': 'ring',
                  'alertId': '41',
                  'orderUuid': 'u',
                  'storeId': '9',
                  'title': 'T',
                  'body': 'B',
                })!
                as AlertRang)
            .alert;
    expect(a.toMap(), <String, String>{
      'alertId': '41',
      'orderUuid': 'u',
      'storeId': '9',
      'title': 'T',
      'body': 'B',
    });
    expect(
      (alert(<Object?, Object?>{'event': 'stop', 'alertId': '41'})!
              as AlertStopped)
          .alertId,
      '41',
    );
    expect(
      alert(<Object?, Object?>{'event': 'test', 'alertId': 'test'}),
      isA<AlertTested>(),
    );
    expect(
      MethodChannelAlertPlatform.eventOf('opened', null),
      isA<AlertOpened>(),
    );
    for (final RingState s in RingState.values) {
      expect(
        (MethodChannelAlertPlatform.eventOf('ringing', s.name)!
                as RingStateChanged)
            .state,
        s,
      );
    }
  });

  test('what this build does not know is left alone', () {
    expect(MethodChannelAlertPlatform.eventOf('alert', null), isNull);
    expect(
      alert(<Object?, Object?>{'event': 'dance', 'alertId': '41'}),
      isNull,
    );
    expect(alert(<Object?, Object?>{'event': 'ring'}), isNull);
    expect(MethodChannelAlertPlatform.eventOf('new', 1), isNull);
  });

  test('ring, closed, signedIn and the system pages go to the phone', () async {
    answer((MethodCall c) => c.method == 'ring' ? 'dnd' : true);
    const AlertPlatform phone = MethodChannelAlertPlatform();
    expect(
      await phone.ring(
        ring: const <RingingAlert>[RingingAlert(alertId: '41')],
        quiet: const <String>['42'],
      ),
      RingState.dnd,
    );
    await phone.closed('41', known: true);
    await phone.signedIn(false);
    expect(await phone.openAppSettings(), isTrue);
    expect(await phone.openSoundSettings(), isTrue);
    expect(await phone.openDndSettings(), isTrue);
    expect(calls.map((MethodCall c) => c.method), <String>[
      'ring',
      'closed',
      'signedIn',
      'openAppSettings',
      'openSoundSettings',
      'openDndSettings',
    ]);
    final Map<Object?, Object?> ring =
        calls.first.arguments as Map<Object?, Object?>;
    expect(ring['quiet'], <String>['42']);
    expect(
      (ring['ring']! as List<Object?>).single,
      containsPair('alertId', '41'),
    );
    expect(calls[1].arguments, <String, Object?>{
      'alertId': '41',
      'known': true,
    });
  });

  test('a phone that fails: no exception, nothing known', () async {
    answer((MethodCall _) => throw PlatformException(code: 'x'));
    const AlertPlatform phone = MethodChannelAlertPlatform();
    expect((await phone.status()).known, isFalse);
    await phone.signedIn(false);
    expect(await phone.openDndSettings(), isFalse);
    answer(null);
    expect((await phone.status()).known, isFalse);
    expect(await phone.takeOpened(), isNull);
  });
}
