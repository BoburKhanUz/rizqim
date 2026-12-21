/// Local scrubbing of error text before it is queued. The server scrubs again; this is the first line of defence
/// so that nothing sensitive is ever written to the device's disk.
library;

const int maxMessageChars = 500;
const int maxStackChars = 6000;
const int maxEntryBytes = 8 * 1024;

final RegExp _url = RegExp(r'''[a-zA-Z][a-zA-Z0-9+.\-]*://[^\s"'<>)]*''');
final RegExp _email = RegExp(r'[\w.+\-]+@[\w\-]+(\.[\w\-]+)+');
final RegExp _bearer = RegExp(
  r'(bearer|basic|token|authorization)\s*[:=]?\s*\S+',
  caseSensitive: false,
);
final RegExp _longDigits = RegExp(r'\+?\d[\d\s\-()]{5,}\d');
final RegExp _longToken = RegExp(r'[A-Za-z0-9_\-+/=]{24,}');

/// Query string and hash of a URL/path are dropped (`/orders/12?tab=pay#x` -> `/orders/12`).
String stripQuery(String path) {
  var out = path;
  final int hash = out.indexOf('#');
  if (hash >= 0) out = out.substring(0, hash);
  final int q = out.indexOf('?');
  if (q >= 0) out = out.substring(0, q);
  return out;
}

/// Removes URLs (host and query), e-mails, token-like strings and numbers of 7+ digits (phones, ids, accounts).
String scrubText(String input) {
  var s = input.replaceAllMapped(_url, (Match m) => '[url]');
  s = s.replaceAll(_email, '[email]');
  s = s.replaceAll(_bearer, '[Filtered]');
  s = s.replaceAllMapped(_longDigits, (Match m) {
    final int digits = RegExp(r'\d').allMatches(m[0]!).length;
    return digits >= 7 ? '[num]' : m[0]!;
  });
  s = s.replaceAll(_longToken, '[token]');
  return s;
}

/// Stack lines keep `package:` / `dart:` frames only after scrubbing (file paths on disk are dropped).
String scrubStack(String stack) {
  final List<String> lines = stack.split('\n');
  final StringBuffer out = StringBuffer();
  for (final String line in lines.take(40)) {
    out.writeln(scrubText(line));
    if (out.length >= maxStackChars) break;
  }
  final String text = out.toString().trimRight();
  return text.length > maxStackChars ? text.substring(0, maxStackChars) : text;
}

String clip(String s, int max) => s.length <= max ? s : s.substring(0, max);

/// Context keeps small facts only: short strings, numbers and booleans; keys that look personal are dropped.
Map<String, Object?> scrubContext(Map<String, Object?> context) {
  final Map<String, Object?> out = <String, Object?>{};
  for (final MapEntry<String, Object?> e in context.entries) {
    if (out.length >= 10) break;
    final String key = e.key.toLowerCase();
    if (!allowedContextKeys.contains(key) || _personalKey.hasMatch(key)) {
      continue;
    }
    final Object? v = e.value;
    if (v is num || v is bool) {
      out[e.key] = v;
    } else if (v is String) {
      out[e.key] = clip(scrubText(stripQuery(v)), 80);
    }
  }
  return out;
}

final RegExp _personalKey = RegExp(
  r'phone|token|email|name|address|telegram|customer|receipt|card|pin|password|secret',
);

/// Flat scalar keys the server keeps in `context`; anything else would be dropped there anyway.
const Set<String> allowedContextKeys = <String>{
  'screen',
  'route',
  'component',
  'action',
  'online',
  'locale',
  'app_version',
  'build',
  'status',
  'status_code',
  'method',
  'endpoint',
  'connection',
  'retry',
  'count',
  'os',
  'os_version',
  'device_model',
  'paired',
  'offline_queue',
};

const Set<String> allowedPlatforms = <String>{
  'android',
  'ios',
  'windows',
  'linux',
  'macos',
  'sunmi',
  'unknown',
};

/// One of [allowedPlatforms]; anything else becomes `unknown`.
String normalizePlatform(String? p) {
  final String v = (p ?? '').toLowerCase();
  return allowedPlatforms.contains(v) ? v : 'unknown';
}

final RegExp _releasePattern = RegExp(
  r'^(\d+\.\d+\.\d+([+\-][0-9A-Za-z.\-]+)?|[0-9a-fA-F]{7,40})$',
);

/// The release when it looks like a version or a commit, else null (the field is then omitted).
String? validRelease(String? r) =>
    r != null && _releasePattern.hasMatch(r) ? r : null;
