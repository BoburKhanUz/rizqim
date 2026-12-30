import 'dart:convert';
import 'dart:io';

import '../models/json.dart';

/// The contract fixtures (`packages/api-spec/fixtures/courier/*.json`, and `fleet.*` from the folder beside it: RIZQIM's
/// own couriers), read from the repository: the only source of
/// the shapes the fake server answers with.
class CourierFixtures {
  CourierFixtures([String? directory]) : directory = directory ?? _find();

  final String directory;
  final Map<String, Json> _cache = <String, Json>{};

  static String _find() {
    Directory dir = Directory.current.absolute;
    for (var i = 0; i < 8; i++) {
      final Directory candidate = Directory(
        '${dir.path}/packages/api-spec/fixtures/courier',
      );
      if (candidate.existsSync()) return candidate.path;
      dir = dir.parent;
    }
    throw StateError(
      'packages/api-spec/fixtures/courier not found above ${Directory.current.path}',
    );
  }

  File _file(String name) => File(
    name.startsWith('fleet.')
        ? '${Directory(directory).parent.path}/fleet/$name.json'
        : '$directory/$name.json',
  );

  bool has(String name) => _file(name).existsSync();

  /// Every name in [directory] (without `.json`).
  List<String> get names => <String>[
    for (final FileSystemEntity f in Directory(directory).listSync())
      if (f.path.endsWith('.json'))
        f.uri.pathSegments.last.replaceAll('.json', ''),
  ]..sort();

  /// The whole fixture file (a fresh copy).
  Json fixture(String name) {
    final Json loaded = _cache[name] ??= () {
      final File f = _file(name);
      if (!f.existsSync()) throw StateError('no fixture ${f.path}');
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
