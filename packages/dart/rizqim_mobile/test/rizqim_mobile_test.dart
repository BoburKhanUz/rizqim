import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
// The library is empty for now: the import proves that it resolves and compiles
// ignore: unused_import
import 'package:rizqim_mobile/rizqim_mobile.dart';

void main() {
  test('the shared package does not depend on an app or an app\'s data', () {
    final String pubspec = File('pubspec.yaml').readAsStringSync();
    expect(
      RegExp(
        r'^\s+(rizqim_courier|courier_data|rizqim_partner|partner_data):',
        multiLine: true,
      ).hasMatch(pubspec),
      isFalse,
    );
  });
}
