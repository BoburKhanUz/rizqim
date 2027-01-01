import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The partner app adds no external package but [_ombor] (docs/PHASE8_PLAN.md section 3, "Paketlar"): whatever else
/// partner/mobile and partner_data declare, the courier app (courier/ and courier_data) declares too, with the same
/// version constraint. A `path:` dependency is one of this repository's own packages and is not external.
void main() {
  final Map<String, String> courier = <String, String>{
    ..._external(_read('../../courier/pubspec.yaml')),
    ..._external(_read('../../courier/packages/courier_data/pubspec.yaml')),
  };

  test('the courier set was read', () {
    expect(courier['firebase_messaging'], '^17.2.0');
    expect(courier['flutter'], 'sdk: flutter');
    expect(courier['dio'], '^5.9.0');
    expect(courier, isNot(contains('courier_data')));
  });

  for (final String path in <String>[
    'pubspec.yaml',
    'packages/partner_data/pubspec.yaml',
  ]) {
    test('$path declares nothing outside the courier set', () {
      expect(
        _outside(_read(path), <String, String>{
          ...courier,
          if (path == 'pubspec.yaml') ..._ombor,
        }),
        isEmpty,
      );
    });
  }

  test('a new package, another version and a git package are all reported', () {
    const String pubspec = '''
name: x
dependencies:
  # a comment
  flutter:
    sdk: flutter
  local_auth: ^2.0.0
  dio: ^4.0.0
  url_launcher:
    git: https://example.invalid/url_launcher.git

dev_dependencies:
  mocktail: any # trailing comment
dependency_overrides:
  audioplayers: ^7.0.0
''';
    expect(_outside(pubspec, courier), <String>[
      'local_auth',
      'dio',
      'url_launcher',
      'mocktail',
      'audioplayers',
    ]);
  });
}

/// Photos of a paper: the Flutter team's own camera and photo picker, without its parts for other systems, and the
/// encoder of the JPEG that is sent. None of them asks for a permission (docs/STOCK_PHOTO.md, the phone app).
const Map<String, String> _ombor = <String, String>{
  'image': '^4.15.1',
  'image_picker_android': '^0.8.13+26',
  'image_picker_platform_interface': '^2.11.0',
};

String _read(String path) => File(path).readAsStringSync();

List<String> _outside(String pubspec, Map<String, String> allowed) => <String>[
  for (final MapEntry<String, String> e in _external(pubspec).entries)
    if (allowed[e.key] != e.value) e.key,
];

/// name → constraint (or `sdk: <name>`) of every non-path entry of the three dependency sections. The pubspecs of
/// this repository are plain block YAML, so no YAML package is needed (there is none in the courier set).
Map<String, String> _external(String pubspec) {
  final Map<String, String> found = <String, String>{};
  bool inSection = false;
  String? open; // an entry whose value is on the following, deeper lines
  for (final String raw in pubspec.split('\n')) {
    final String line = raw.replaceFirst(RegExp(r'(^|\s)#.*$'), '').trimRight();
    if (line.isEmpty) continue;
    final int indent = line.length - line.trimLeft().length;
    final String text = line.trimLeft();
    if (indent == 0) {
      inSection = RegExp(
        r'^(dependencies|dev_dependencies|dependency_overrides):$',
      ).hasMatch(text);
      open = null;
    } else if (!inSection) {
      continue;
    } else if (indent == 2) {
      final int colon = text.indexOf(':');
      final String name = text.substring(0, colon);
      final String value = text.substring(colon + 1).trim();
      open = value.isEmpty ? name : null;
      found[name] = value;
    } else if (open != null) {
      if (text.startsWith('path:')) {
        found.remove(open);
        open = null;
      } else {
        found[open] = text;
      }
    }
  }
  return found;
}
