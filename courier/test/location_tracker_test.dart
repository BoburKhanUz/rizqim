import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/location_tracker.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const MethodChannel channel = MethodChannel('uz.rizqim.courier/tracker');
  const MethodChannelLocationTracker tracker = MethodChannelLocationTracker();
  final List<MethodCall> calls = <MethodCall>[];

  void answer(Object? Function(MethodCall call) handler) {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, (MethodCall call) async {
          calls.add(call);
          return handler(call);
        });
  }

  setUp(calls.clear);
  tearDown(
    () => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, null),
  );

  test('start sends the configuration the Kotlin side reads', () async {
    answer((MethodCall _) => null);
    final String ingest = 'ingest-${'x' * 6}';
    final TrackerStartResult result = await tracker.start(
      TrackerStart(
        mode: TrackerMode.ingest,
        url: 'https://api.test/api/v1/courier/locations',
        token: ingest,
      ),
    );
    expect(result, TrackerStartResult.started);
    expect(calls.single.method, 'start');
    expect(calls.single.arguments, <String, Object?>{
      'mode': 'ingest',
      'url': 'https://api.test/api/v1/courier/locations',
      'token': ingest,
      'activeDelivery': false,
      'trackIdle': true,
      'keepActive': false,
      'label': '',
      'attempt': '',
    });
  });

  test('a field test start names its scenario and attempt', () async {
    answer((MethodCall _) => null);
    await tracker.start(
      const TrackerStart(
        mode: TrackerMode.test,
        url: 'https://h.test/v1/health',
        activeDelivery: true,
        keepActive: true,
        label: 'walk60',
        attempt: '2',
      ),
    );
    final Map<Object?, Object?> sent =
        calls.single.arguments as Map<Object?, Object?>;
    expect(sent['keepActive'], isTrue);
    expect(sent['label'], 'walk60');
    expect(sent['attempt'], '2');
    expect(sent['token'], isNull);
  });

  test('a service that cannot come back by itself is "stuck"', () {
    // "only this time" ended with the app: wanted, not running, no permission
    expect(
      const TrackerStatus(wanted: true, locationEnabled: true).stuck,
      isTrue,
    );
    expect(
      const TrackerStatus(wanted: true, permission: true).stuck,
      isTrue,
      reason: 'location is switched off',
    );
    // killed, and everything it needs is there: it returns when the app is opened
    expect(
      const TrackerStatus(
        wanted: true,
        permission: true,
        locationEnabled: true,
      ).stuck,
      isFalse,
    );
    expect(const TrackerStatus().stuck, isFalse);
    expect(const TrackerStatus(running: true, wanted: true).stuck, isFalse);
  });

  test('a refusal comes back as its reason', () async {
    for (final (String code, TrackerStartResult expected)
        in <(String, TrackerStartResult)>[
          ('permission', TrackerStartResult.permission),
          ('permission_coarse', TrackerStartResult.permissionCoarse),
          ('location_off', TrackerStartResult.locationOff),
          ('not_allowed', TrackerStartResult.notAllowed),
          ('config', TrackerStartResult.config),
        ]) {
      answer((MethodCall _) => code);
      expect(
        await tracker.start(
          const TrackerStart(mode: TrackerMode.test, url: 'https://h.test'),
        ),
        expected,
      );
    }
  });

  test(
    'a platform error on start is "not allowed", never an exception',
    () async {
      answer(
        (MethodCall _) => throw PlatformException(code: 'courier_channel'),
      );
      expect(
        await tracker.start(
          const TrackerStart(mode: TrackerMode.test, url: 'https://h.test'),
        ),
        TrackerStartResult.notAllowed,
      );
    },
  );

  test('without the platform side every call answers quietly', () async {
    // no handler: MissingPluginException underneath
    expect(
      await tracker.start(
        const TrackerStart(mode: TrackerMode.test, url: 'https://h.test'),
      ),
      TrackerStartResult.unsupported,
    );
    await tracker.stop();
    final TrackerStatus status = await tracker.status();
    expect(status.running, isFalse);
    expect(status.wanted, isFalse);
    expect(await tracker.fieldTestLog(), '');
    expect((await tracker.device()).name, '');
    expect(await tracker.share('x'), isFalse);
    expect(await tracker.openBatterySettings(), isFalse);
  });

  test('status and device facts are read from the channel maps', () async {
    answer(
      (MethodCall call) => switch (call.method) {
        'status' => <String, Object?>{
          'running': true,
          'wanted': true,
          'mode': 'test',
          'source': 'fused',
          'regime': 'active',
          'buffered': 4,
          'lastFixAt': 1798000000000,
          'lastUploadAt': null,
          'lastStatus': 200,
          'lastStop': null,
          'rev': 'r7',
          'permission': false,
          'permissionCoarse': true,
          'locationEnabled': true,
        },
        'device' => <String, Object?>{
          'manufacturer': 'Xiaomi',
          'model': 'Redmi Note 12',
          'sdk': 34,
          'release': '14',
          'batteryUnrestricted': true,
          'powerSave': false,
        },
        _ => null,
      },
    );
    final TrackerStatus status = await tracker.status();
    expect(status.running, isTrue);
    expect(status.source, 'fused');
    expect(status.buffered, 4);
    expect(
      status.lastFixAt,
      DateTime.fromMillisecondsSinceEpoch(1798000000000),
    );
    expect(status.lastUploadAt, isNull);
    expect(status.lastStatus, 200);
    expect(status.rev, 'r7');
    expect(status.permission, isFalse);
    expect(status.permissionCoarse, isTrue);
    final DeviceFacts device = await tracker.device();
    expect(device.name, 'Xiaomi Redmi Note 12');
    expect(device.batteryUnrestricted, isTrue);
  });

  test('share passes the text and the subject', () async {
    answer((MethodCall _) => true);
    expect(await tracker.share('natija', subject: 'mavzu'), isTrue);
    expect(calls.single.arguments, <String, Object?>{
      'text': 'natija',
      'subject': 'mavzu',
    });
  });
}
