import 'package:test/test.dart';

import '../test/support/server_check.dart';
import '../test/support/server_scenarios.dart';
import 'real_server.dart';

/// The app's data layer against Laravel. Run by `partner/mobile/tool/server-check.sh`; `dart test` alone does not come
/// here.
void main() {
  late RealCheckServer server;
  setUpAll(() async => server = await RealCheckServer.start());
  tearDownAll(() => server.stop());

  for (final MapEntry<String, Future<void> Function(CheckRun)> s
      in serverScenarios.entries) {
    test(s.key, () async {
      final CheckRun real = CheckRun(server);
      addTearDown(real.close);
      await s.value(real);
      await real.lastLook();
      // What the fake answers to the same requests
      printOnFailure('the real server did as expected; on the fake one:');
      final CheckRun fake = CheckRun(FakeCheckServer());
      addTearDown(fake.close);
      await s.value(fake);
      await fake.lastLook();
      final List<String> differences = <String>[
        for (final (int i, CheckPhone p) in real.phones.indexed)
          ..._compare(p.line, fake.phones[i].line, 'phone ${i + 1}'),
      ];
      if (differences.isNotEmpty) fail(differences.join('\n\n'));
    }, timeout: const Timeout(Duration(minutes: 2)));
  }
}

/// Whether the two servers gave the same answers to the same requests. Of the requests the person makes: all of them,
/// in order. Of the reads and refreshes: every kind of answer that both gave is compared by its last one, for how many
/// there are depends on which of two reads finds a token spent.
List<String> _compare(CheckLine real, CheckLine fake, String who) {
  bool own(String route) =>
      !route.startsWith('GET') && !route.endsWith('/auth/refresh');
  Map<String, List<String>> told(CheckLine line) {
    final Map<String, List<String>> out = <String, List<String>>{};
    for (final ({String route, String answer}) t in line.transcript) {
      (out[t.route] ??= <String>[]).add(t.answer);
    }
    return out;
  }

  final Map<String, List<String>> a = told(real);
  final Map<String, List<String>> b = told(fake);
  final List<String> out = <String>[];
  for (final String route in <String>{...a.keys, ...b.keys}) {
    final List<String> ra = a[route] ?? const <String>[];
    final List<String> rb = b[route] ?? const <String>[];
    if (own(route)) {
      for (int i = 0; i < ra.length || i < rb.length; i++) {
        out.addAll(
          _same(
            '$who, $route, answer ${i + 1}',
            ra.elementAtOrNull(i) ?? 'none',
            rb.elementAtOrNull(i) ?? 'none',
          ),
        );
      }
      continue;
    }
    // By status and by what is in it: an empty list says nothing about the rows of another
    for (final String status in <String>{
      for (final String x in <String>[...ra, ...rb]) x.split(' ').first,
    }) {
      List<String> of(List<String> all) => <String>[
        for (final String x in all)
          if (x.startsWith('$status ')) x,
      ];
      final List<String> x = of(ra);
      final List<String> y = of(rb);
      if (x.isEmpty != y.isEmpty) {
        out.add(
          '$who, $route: $status only by the ${x.isEmpty ? 'fake' : 'real server'}',
        );
      } else {
        out.addAll(_same('$who, $route, the last $status', x.last, y.last));
      }
    }
  }
  return out;
}

List<String> _same(String what, String real, String fake) {
  if (real == fake) return const <String>[];
  final List<String> x = real.split('\n');
  final List<String> y = fake.split('\n');
  return <String>[
    '$what (- the real server, + the fake):\n'
        '${x.where((String l) => !y.contains(l)).map((String l) => '- $l').join('\n')}\n'
        '${y.where((String l) => !x.contains(l)).map((String l) => '+ $l').join('\n')}',
  ];
}
