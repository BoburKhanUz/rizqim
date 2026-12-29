import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/shell/wait.dart';

void main() {
  test('a wait is a clock face, with hours from an hour on', () {
    expect(
      <String>[
        waitLabel(const Duration(seconds: 95)),
        waitLabel(const Duration(minutes: 59, seconds: 59)),
        waitLabel(const Duration(hours: 22, minutes: 5)),
      ],
      <String>['1:35', '59:59', '22:05:00'],
    );
  });
}
