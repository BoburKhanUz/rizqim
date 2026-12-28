import 'dart:convert';
import 'dart:io';

import '../models/json.dart';

/// The contract fixtures (`packages/api-spec/fixtures/partner/*.json`), read from the repository: the only source of
/// the shapes the fake server answers with.
class PartnerFixtures {
  PartnerFixtures([String? directory])
    : directory = directory ?? _find('partner');

  /// Those of the courier module (`fixtures/courier`): its refusals reach this app too.
  PartnerFixtures.courier() : directory = _find('courier');

  final String directory;
  final Map<String, Json> _cache = <String, Json>{};

  static String _find(String contract) {
    Directory dir = Directory.current.absolute;
    for (var i = 0; i < 8; i++) {
      final Directory candidate = Directory(
        '${dir.path}/packages/api-spec/fixtures/$contract',
      );
      if (candidate.existsSync()) return candidate.path;
      dir = dir.parent;
    }
    throw StateError(
      'packages/api-spec/fixtures/$contract not found above ${Directory.current.path}',
    );
  }

  bool has(String name) => File('$directory/$name.json').existsSync();

  /// Every fixture name (without `.json`).
  List<String> get names => <String>[
    for (final FileSystemEntity f in Directory(directory).listSync())
      if (f.path.endsWith('.json'))
        f.uri.pathSegments.last.replaceAll('.json', ''),
  ]..sort();

  /// The whole fixture file (a fresh copy).
  Json fixture(String name) {
    final Json loaded = _cache[name] ??= () {
      final File f = File('$directory/$name.json');
      if (!f.existsSync()) throw StateError('no fixture $name in $directory');
      return jsonOf(jsonDecode(f.readAsStringSync()))!;
    }();
    return jsonCopy(loaded)! as Json;
  }

  int status(String name) => intOf(fixture(name)['status']) ?? 200;

  /// The response envelope.
  Json response(String name) => jsonOf(fixture(name)['response'])!;

  /// `response.data`.
  Json data(String name) =>
      jsonOf(response(name)['data']) ?? <String, Object?>{};
}
