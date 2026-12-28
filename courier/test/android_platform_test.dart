import 'dart:io';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';

/// What wave K1-A4 puts into the Android project: checked on the files, because no phone runs in CI.
void main() {
  final String manifest = File('android/app/src/main/AndroidManifest.xml')
      .readAsStringSync();

  test('every link the app opens is declared in <queries>', () {
    final String queries = manifest.substring(manifest.indexOf('<queries>'));
    for (final String scheme in <String>[
      'tel',
      'yandexnavi',
      'yandexmaps',
      'dgis',
      'google.navigation',
      'geo',
      'https',
    ]) {
      expect(queries, contains('android:scheme="$scheme"'), reason: scheme);
    }
  });

  test('a push never starts a Flutter engine, and has an icon and a channel to fall back on', () {
    expect(
      manifest,
      matches(
        RegExp(
          r'android:name="firebase_messaging_background_handler_enabled"\s+android:value="false"',
        ),
      ),
    );
    expect(
      manifest,
      matches(
        RegExp(
          r'com\.google\.firebase\.messaging\.default_notification_channel_id"\s+android:value="orders"',
        ),
      ),
    );
    expect(
      manifest,
      matches(
        RegExp(
          r'com\.google\.firebase\.messaging\.default_notification_icon"\s+android:resource="@drawable/ic_stat_courier"',
        ),
      ),
    );
    // no Dart file registers a background handler or an entry point for one
    for (final FileSystemEntity entry in Directory(
      'lib',
    ).listSync(recursive: true)) {
      if (entry is! File || !entry.path.endsWith('.dart')) continue;
      final String source = entry.readAsStringSync();
      expect(
        source,
        isNot(contains('onBackgroundMessage(')),
        reason: entry.path,
      );
      expect(
        source,
        isNot(contains('onDidReceiveBackgroundNotificationResponse:')),
        reason: entry.path,
      );
    }
  });

  test('nothing the wave adds is reachable from other apps', () {
    // every component the app's own manifest declares, except the launcher activity, is not exported
    for (final RegExpMatch m in RegExp(
      r'<(service|receiver|provider|activity)\b([^>]*)>',
      dotAll: true,
    ).allMatches(manifest)) {
      final String attributes = m.group(2)!;
      if (attributes.contains('.MainActivity')) continue;
      expect(
        attributes,
        contains('android:exported="false"'),
        reason: attributes,
      );
    }
  });

  test('the channel ids and the sound are the contract\'s', () {
    expect(CourierPlatform.offersChannelId, 'courier_offers_v1');
    expect(CourierPlatform.plainChannelId, 'orders');
    expect(CourierPlatform.pushType, 'courier_tasks');
    // the service says "there is news" on the same channel when the app is not on the screen
    expect(
      File('android/app/src/main/kotlin/uz/rizqim/courier/LocationService.kt')
          .readAsStringSync(),
      contains('OFFERS_CHANNEL_ID = "${CourierPlatform.offersChannelId}"'),
    );
    expect(
      File('android/app/src/main/res/raw/${CourierPlatform.offerRing}.wav')
          .existsSync(),
      isTrue,
    );
    // kept through resource shrinking: named from Dart and from the channel only
    expect(
      File('android/app/src/main/res/raw/keep.xml').readAsStringSync(),
      contains('@raw/*'),
    );
  });

  test('the classes that move to the shared package later hold no courier constant', () {
    // docs/PHASE7_PLAN.md, "K1-A2 va K1-A4 ga talab": channels, type and names come in as parameters. The one file
    // that names them is courier_platform.dart.
    for (final String name in <String>[
      'device_settings.dart',
      'links.dart',
      'notifications.dart',
      'offer_readiness.dart',
      'permission_flow.dart',
      'push_center.dart',
      'push_payload.dart',
      'token_sync.dart',
    ]) {
      final String source = File('lib/src/platform/$name').readAsStringSync();
      final String code = source
          .split('\n')
          .where((String line) => !line.trimLeft().startsWith('//'))
          .join('\n');
      expect(code.toLowerCase(), isNot(contains('courier')), reason: name);
      expect(code, isNot(contains("'orders'")), reason: name);
    }
  });

  group('the offer ring', () {
    final File file = File('android/app/src/main/res/raw/courier_offer.wav');

    test('is a 25-30 second mono PCM file, small enough for the APK', () {
      final Uint8List bytes = file.readAsBytesSync();
      final ByteData data = ByteData.sublistView(bytes);
      expect(String.fromCharCodes(bytes.sublist(0, 4)), 'RIFF');
      expect(String.fromCharCodes(bytes.sublist(8, 16)), 'WAVEfmt ');
      expect(data.getUint16(20, Endian.little), 1, reason: 'PCM');
      expect(data.getUint16(22, Endian.little), 1, reason: 'mono');
      final int rate = data.getUint32(24, Endian.little);
      expect(data.getUint16(34, Endian.little), 16, reason: 'bits');
      final int samples = data.getUint32(40, Endian.little) ~/ 2;
      expect(samples / rate, inInclusiveRange(25, 30));
      expect(bytes.length, lessThan(1024 * 1024));
    });

    test(
      'is loud, a pattern of bursts, and still rings in its last seconds',
      () {
        final ByteData data = ByteData.sublistView(file.readAsBytesSync());
        final int rate = data.getUint32(24, Endian.little);
        final int samples = data.getUint32(40, Endian.little) ~/ 2;
        final int window = rate ~/ 20;
        final List<bool> sounding = <bool>[];
        int peak = 0;
        double sum = 0;
        for (int i = 0; i < samples; i++) {
          final int v = data.getInt16(44 + i * 2, Endian.little).abs();
          if (v > peak) peak = v;
          sum += v.toDouble() * v;
          if ((i + 1) % window == 0) {
            sounding.add(math.sqrt(sum / window) > 3000);
            sum = 0;
          }
        }
        expect(peak, inInclusiveRange(29000, 32767));
        final double share =
            sounding.where((bool b) => b).length / sounding.length;
        expect(share, inInclusiveRange(0.2, 0.7));
        int bursts = 0;
        for (int i = 1; i < sounding.length; i++) {
          if (sounding[i] && !sounding[i - 1]) bursts++;
        }
        expect(bursts, greaterThanOrEqualTo(20));
        expect(
          sounding.sublist(sounding.length - 60).where((bool b) => b),
          isNotEmpty,
        );
        // it starts and ends in silence, so a loop has no click
        expect(data.getInt16(44, Endian.little).abs(), lessThan(200));
        expect(
          data.getInt16(44 + (samples - 1) * 2, Endian.little).abs(),
          lessThan(200),
        );
      },
    );

    test('is the output of the script in the repository, which uses the standard library only', () {
      final String script = File('tool/make_offer_ring.py').readAsStringSync();
      expect(script, contains('courier_offer.wav'));
      final Iterable<String> imports = RegExp(
        r'^(?:import|from)\s+(\w+)',
        multiLine: true,
      ).allMatches(script).map((RegExpMatch m) => m.group(1)!);
      expect(
        imports.toSet().difference(<String>{
          'math',
          'struct',
          'sys',
          'pathlib',
        }),
        isEmpty,
      );
      final ProcessResult check = Process.runSync('python3', <String>[
        'tool/make_offer_ring.py',
        '--check',
      ]);
      expect(check.exitCode, 0, reason: '${check.stdout}${check.stderr}');
    });
  });
}
