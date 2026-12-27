import 'dart:convert';
import 'dart:math';

/// CRC-32 (IEEE) of [bytes].
int crc32(List<int> bytes) {
  var crc = 0xFFFFFFFF;
  for (final int b in bytes) {
    crc ^= b;
    for (var i = 0; i < 8; i++) {
      crc = (crc & 1) != 0 ? (crc >> 1) ^ 0xEDB88320 : crc >> 1;
    }
  }
  return (crc ^ 0xFFFFFFFF) & 0xFFFFFFFF;
}

/// One journal line: `<crc32 of the json, 8 hex> <json>`. A line whose checksum does not match (torn by a power loss,
/// damaged on the disk) is never read as a record.
String encodeLine(Map<String, Object?> record) {
  final String json = jsonEncode(record);
  return '${crc32(utf8.encode(json)).toRadixString(16).padLeft(8, '0')} $json';
}

/// The record of [line], or `null` when the line is torn, damaged or not a record.
///
/// Format 0 (builds before the checksum) wrote the bare JSON object; it is still read.
Map<String, Object?>? decodeLine(String line) {
  String json;
  if (line.startsWith('{')) {
    json = line;
  } else {
    if (line.length < 10 || line[8] != ' ') return null;
    final int? sum = int.tryParse(line.substring(0, 8), radix: 16);
    json = line.substring(9);
    if (sum == null || sum != crc32(utf8.encode(json))) return null;
  }
  try {
    final Object? v = jsonDecode(json);
    return v is Map<String, Object?> ? v : null;
  } on FormatException {
    return null;
  }
}

final Random _secure = Random.secure();

/// UUID v7 (RFC 9562): 48 bits of Unix milliseconds, then random. `op_id`s and Idempotency-Keys.
String uuidV7(DateTime now, [Random? random]) {
  final Random r = random ?? _secure;
  final int ms = max(0, now.millisecondsSinceEpoch);
  final List<int> b = List<int>.generate(16, (_) => r.nextInt(256));
  for (var i = 0; i < 6; i++) {
    b[i] = (ms ~/ pow(256, 5 - i).toInt()) & 0xff;
  }
  b[6] = (b[6] & 0x0f) | 0x70;
  b[8] = (b[8] & 0x3f) | 0x80;
  String hex(int from, int to) => <String>[
    for (var i = from; i < to; i++) b[i].toRadixString(16).padLeft(2, '0'),
  ].join();
  return '${hex(0, 4)}-${hex(4, 6)}-${hex(6, 8)}-${hex(8, 10)}-${hex(10, 16)}';
}
