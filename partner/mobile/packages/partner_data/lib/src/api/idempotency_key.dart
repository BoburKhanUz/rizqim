import 'dart:math';

/// A UUID (v4): the same on every attempt of one press.
String newIdempotencyKey(Random random) {
  final List<int> b = <int>[for (int i = 0; i < 16; i++) random.nextInt(256)];
  b[6] = b[6] & 0x0f | 0x40;
  b[8] = b[8] & 0x3f | 0x80;
  final String hex = <String>[
    for (final int x in b) x.toRadixString(16).padLeft(2, '0'),
  ].join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-'
      '${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}
