import 'dart:convert';
import 'dart:io';

/// A frozen answer of the courier contract (`packages/api-spec/fixtures/courier/<name>.json`), read from the repository
/// (a fresh copy): the fake backend's accounts and the tests' numbers both come from it.
Map<String, Object?> courierFixture(String name) {
  Directory dir = Directory.current.absolute;
  while (!Directory('${dir.path}/packages/api-spec').existsSync()) {
    if (dir.parent.path == dir.path) {
      throw StateError('no packages/api-spec above ${Directory.current.path}');
    }
    dir = dir.parent;
  }
  return jsonDecode(
    File('${dir.path}/packages/api-spec/fixtures/courier/$name.json')
        .readAsStringSync(),
  ) as Map<String, Object?>;
}

/// `response.data` of [courierFixture].
Object? courierFixtureData(String name) =>
    (courierFixture(name)['response']! as Map<String, Object?>)['data'];
