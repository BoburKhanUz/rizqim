import 'dart:convert';
import 'dart:io';

import 'package:partner_data/src/testing/name_key.dart';
import 'package:test/test.dart';

/// The fake finds an ingredient by its name as the server does: on the server's own table of cases.
void main() {
  final Map<String, Object?> table = jsonDecode(
    File('../../../../backend/tests/Fixtures/name_key_cases.json')
        .readAsStringSync(),
  ) as Map<String, Object?>;
  test('a name has the key the server gives it', () {
    for (final Object? one in table['cases']! as List<Object?>) {
      final [Object? name, Object? key] = one! as List<Object?>;
      expect(nameKey(name! as String), key, reason: '$name');
    }
  });
}
