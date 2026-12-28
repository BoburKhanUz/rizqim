import 'package:test/test.dart';

import 'support/server_check.dart';
import 'support/server_scenarios.dart';

/// The scenarios of the server check on the fake server. `courier/tool/server-check.sh` runs them on the real one too.
void main() {
  for (final MapEntry<String, Future<void> Function(CheckRun)> s
      in serverScenarios.entries) {
    test(s.key, () async {
      final CheckRun run = CheckRun(FakeCheckServer());
      addTearDown(run.close);
      await s.value(run);
    });
  }
}
