/// Lenient JSON readers: the one place a wrong type, a missing key or a new field is absorbed. A model built with
/// these never throws on a server answer; what it cannot read becomes `null`, a default or an `unknown` enum value.
library;

typedef Json = Map<String, Object?>;

Json? jsonOf(Object? v) {
  if (v is Json) return v;
  if (v is Map) {
    return <String, Object?>{
      for (final MapEntry<Object?, Object?> e in v.entries) '${e.key}': e.value,
    };
  }
  return null;
}

List<Json> jsonListOf(Object? v) => <Json>[
  if (v is List)
    for (final Object? e in v)
      if (e is Map) jsonOf(e)!,
];

List<String> stringsOf(Object? v) => <String>[
  if (v is List)
    for (final Object? e in v)
      if (e is String) e,
];

String? stringOf(Object? v) {
  if (v is String) return v;
  if (v is num || v is bool) return '$v';
  return null;
}

int? intOf(Object? v) {
  if (v is int) return v;
  if (v is num) return v.toInt();
  if (v is String) return int.tryParse(v);
  return null;
}

double? doubleOf(Object? v) {
  if (v is num) return v.toDouble();
  if (v is String) return double.tryParse(v);
  return null;
}

bool boolOf(Object? v, {bool orElse = false}) {
  if (v is bool) return v;
  if (v is num) return v != 0;
  if (v == 'true' || v == '1') return true;
  if (v == 'false' || v == '0') return false;
  return orElse;
}

/// ISO 8601 with a zone → UTC; anything else `null`. A time without a zone would be read as the phone's own.
DateTime? timeOf(Object? v) {
  final DateTime? t = v is String ? DateTime.tryParse(v) : null;
  return t != null && t.isUtc ? t : null;
}

/// Money is a decimal string in so'm (`"85000.00"`); a number is accepted too.
String? moneyOf(Object? v) {
  if (v is String && v.isNotEmpty) return v;
  if (v is num) return v.toStringAsFixed(2);
  return null;
}

/// The API's time format: UTC with microseconds (`2027-01-15T09:00:00.000000Z`).
String isoUtc(DateTime t) {
  final DateTime u = t.toUtc();
  String p(int n, [int w = 2]) => n.toString().padLeft(w, '0');
  return '${p(u.year, 4)}-${p(u.month)}-${p(u.day)}T${p(u.hour)}:${p(u.minute)}:${p(u.second)}'
      '.${p(u.millisecond, 3)}${p(u.microsecond, 3)}Z';
}

/// A deep copy of plain JSON (maps, lists, scalars).
Object? jsonCopy(Object? v) {
  if (v is Map) {
    return <String, Object?>{
      for (final MapEntry<Object?, Object?> e in v.entries)
        '${e.key}': jsonCopy(e.value),
    };
  }
  if (v is List) return <Object?>[for (final Object? e in v) jsonCopy(e)];
  return v;
}
