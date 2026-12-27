import 'dart:io';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';

/// The ring (android/app/src/main/res/raw/order_alert.wav) is made by tool/make_ring.py, which is in the
/// repository; `python3 tool/make_ring.py --check` proves the file is that script's output. Here: that the file is
/// what the alert module expects of it (docs/PHASE8_PLAN.md 4.2: 25-30 s, loud, unlike an ordinary notification).
void main() {
  final File file = File('android/app/src/main/res/raw/order_alert.wav');

  test(
    'the ring is a 25-30 second mono PCM file, small enough for the APK',
    () {
      final Uint8List bytes = file.readAsBytesSync();
      final ByteData data = ByteData.sublistView(bytes);
      expect(String.fromCharCodes(bytes.sublist(0, 4)), 'RIFF');
      expect(String.fromCharCodes(bytes.sublist(8, 16)), 'WAVEfmt ');
      expect(data.getUint16(20, Endian.little), 1, reason: 'PCM');
      expect(data.getUint16(22, Endian.little), 1, reason: 'mono');
      final int rate = data.getUint32(24, Endian.little);
      expect(data.getUint16(34, Endian.little), 16, reason: 'bits');
      expect(String.fromCharCodes(bytes.sublist(36, 40)), 'data');
      final int samples = data.getUint32(40, Endian.little) ~/ 2;
      final double seconds = samples / rate;
      expect(seconds, inInclusiveRange(25, 30));
      expect(bytes.length, lessThan(2 * 1024 * 1024));
    },
  );

  test('the ring is loud, and a pattern of bursts rather than one chime', () {
    final ByteData data = ByteData.sublistView(file.readAsBytesSync());
    final int rate = data.getUint32(24, Endian.little);
    final int samples = data.getUint32(40, Endian.little) ~/ 2;
    int peak = 0;
    // 50 ms windows: which of them sound
    final int window = rate ~/ 20;
    final List<bool> sounding = <bool>[];
    double sum = 0;
    int loud = 0;
    for (int i = 0; i < samples; i++) {
      final int v = data.getInt16(44 + i * 2, Endian.little).abs();
      if (v > peak) peak = v;
      sum += v.toDouble() * v;
      if ((i + 1) % window == 0) {
        final double rms = math.sqrt(sum / window);
        sounding.add(rms > 3000);
        if (rms > 3000) loud++;
        sum = 0;
      }
    }
    // close to full scale without clipping
    expect(peak, inInclusiveRange(29000, 32767));
    // it sounds for a good part of the time, with silences between: two rings in each of the fourteen two-second
    // phrases (the four short bursts of a ring are closer together than this 50 ms grid resolves)
    expect(loud / sounding.length, inInclusiveRange(0.2, 0.6));
    int bursts = 0;
    for (int i = 1; i < sounding.length; i++) {
      if (sounding[i] && !sounding[i - 1]) bursts++;
    }
    expect(bursts, inInclusiveRange(25, 60));
    // and it still rings in its last three seconds (it does not fade out early)
    expect(
      sounding.sublist(sounding.length - 60).where((bool b) => b),
      isNotEmpty,
    );
  });

  test('the script that makes the ring is in the repository and uses the standard library only', () {
    final String script = File('tool/make_ring.py').readAsStringSync();
    expect(script, contains('order_alert.wav'));
    final Iterable<String> imports = RegExp(
      r'^(?:import|from)\s+(\w+)',
      multiLine: true,
    ).allMatches(script).map((RegExpMatch m) => m.group(1)!);
    expect(
      imports.toSet().difference(<String>{
        'argparse',
        'hashlib',
        'math',
        'os',
        'struct',
        'sys',
        'wave',
        'array',
        'pathlib',
        'io',
      }),
      isEmpty,
    );
  });
}
