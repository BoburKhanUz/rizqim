import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import '../test/support/server_check.dart';
import '../test/support/server_scenarios.dart';
import 'real_server.dart';

/// The app's data layer against Laravel. Run by `courier/tool/server-check.sh`; `dart test` alone does not come here.
void main() {
  late RealCheckServer server;
  setUpAll(() async => server = await RealCheckServer.start());
  tearDownAll(() => server.stop());

  group('sign-in', () {
    late CheckCourier sardor;
    late CheckPhone phone;
    late AuthRemote auth;

    setUp(() async {
      sardor = await server.courier(await server.store(), 'Sardor');
      final CheckRun run = CheckRun(server);
      addTearDown(run.close);
      phone = await run.phone();
      auth = phone.client.auth.remote;
    });

    Future<PhoneSignIn> verify(String code) => auth.verifyPhoneCode(
      phone: sardor.phone,
      code: code,
      device: RealCheckServer.deviceOf(phone),
      account: 'staff',
    );

    test('a code by SMS, a wrong one, the right one', () async {
      await auth.sendPhoneCode(sardor.phone);
      await expectLater(
        auth.sendPhoneCode(sardor.phone),
        throwsA(
          isA<ApiException>()
              .having((ApiException e) => e.isRateLimited, '429', isTrue)
              .having(
                (ApiException e) => e.retryAfter?.inSeconds,
                'retryAfter',
                inInclusiveRange(1, 60),
              ),
        ),
      );
      final String code = await server.smsCode(sardor.phone, 1);
      await expectLater(
        verify(code == '000000' ? '000001' : '000000'),
        throwsA(
          isA<ApiException>().having(
            (ApiException e) => e.statusCode,
            'status',
            422,
          ),
        ),
      );
      final PhoneSignIn s = await verify(code);
      expect(s.userId, sardor.id);
      expect(s.store!.id, sardor.store);
      // The server names the device; signed in again with that name it is the same one
      expect(s.session.deviceUuid, isNotEmpty);
      expect(
        s.session.accessExpiresAt.difference(DateTime.now()).inMinutes,
        inInclusiveRange(14, 15),
      );
      await phone.client.auth.signInUser(s.session);
      expect((await phone.store.signIn()).courier.id, sardor.id);
    });

    test('an outdated build gets its session and is stopped by `me`', () async {
      await server.minimumVersion('2.0.0');
      try {
        await expectLater(
          phone.signIn(sardor),
          throwsA(
            isA<CourierApiException>()
                .having(
                  (CourierApiException e) => e.reason,
                  'reason',
                  RefusalReason.appOutdated,
                )
                .having(
                  (CourierApiException e) => e.minimumVersion,
                  'minimum',
                  '2.0.0+1',
                ),
          ),
        );
      } finally {
        await server.minimumVersion(null);
      }
      expect((await phone.store.signIn()).courier.id, sardor.id);
    });
  });

  test(
    'the money pages: a server without them (501) is taken quietly',
    () async {
      final CheckCourier sardor = await server.courier(
        await server.store(),
        'Sardor',
      );
      final CheckRun run = CheckRun(server);
      addTearDown(run.close);
      final CheckPhone phone = await run.phone();
      final CourierStore app = await phone.signIn(sardor);
      final bool cash = await app.loadCash();
      final Earnings? earnings = await app.loadEarnings();
      // Built or not: no failure, and what is shown follows `me.cash`
      if (app.me!.cash == null) {
        expect(app.cash, isNull);
        expect(cash, isFalse);
      } else {
        expect(app.cash!.balance, '0.00');
        expect(app.cashEntries, isEmpty);
      }
      if (earnings != null) expect(earnings.total, '0.00');
      expect(await app.loadShiftEarnings(), isNull);
      expect(app.refreshError, isNull);
      expect(app.unanswered, isNull);
    },
  );

  group('a courier\'s day', () {
    for (final MapEntry<String, Future<void> Function(CheckRun)> s
        in serverScenarios.entries) {
      test(s.key, () async {
        final CheckRun real = CheckRun(server);
        addTearDown(real.close);
        await s.value(real);
        await _settle(real);
        // What the fake answers to the same requests
        printOnFailure('the real server did as expected; on the fake one:');
        final CheckRun fake = CheckRun(FakeCheckServer());
        addTearDown(fake.close);
        await s.value(fake);
        await _settle(fake);
        for (final (int i, CheckPhone p) in real.phones.indexed) {
          _compare(p.line, fake.phones[i].line, 'phone ${i + 1}');
        }
      }, timeout: const Timeout(Duration(minutes: 2)));
    }
  });
}

/// The reads a scenario did not wait for are answered: they are compared too.
Future<void> _settle(CheckRun run) async {
  for (final CheckPhone p in run.phones) {
    await p.idle();
  }
}

/// The two servers gave the same answers to the same requests. Of the requests the courier makes: all of them, in
/// order. Of the reads and refreshes, which come when the phone thinks fit (news, a timer, a clock): the last answer of
/// each route, and every delivery in the same state on both.
void _compare(CheckLine real, CheckLine fake, String who) {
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
  for (final String route in <String>{...a.keys, ...b.keys}) {
    final List<String> ra = a[route] ?? const <String>[];
    final List<String> rb = b[route] ?? const <String>[];
    if (own(route)) {
      for (var i = 0; i < ra.length || i < rb.length; i++) {
        _same(
          '$who, $route, answer ${i + 1}',
          ra.elementAtOrNull(i) ?? 'none',
          rb.elementAtOrNull(i) ?? 'none',
        );
      }
    } else if (ra.isNotEmpty && rb.isNotEmpty) {
      _same('$who, $route, the last answer', ra.last, rb.last);
    }
  }
  final Map<String, Set<String>> da = _deliveries(a);
  final Map<String, Set<String>> db = _deliveries(b);
  for (final String state in da.keys.toSet().intersection(db.keys.toSet())) {
    if (da[state]!.intersection(db[state]!).isEmpty) {
      _same('$who, a delivery $state', da[state]!.first, db[state]!.first);
    }
  }
}

/// The deliveries of all lists by what makes them look different.
Map<String, Set<String>> _deliveries(Map<String, List<String>> told) {
  final Map<String, Set<String>> out = <String, Set<String>>{};
  for (final String answer
      in told['GET /v1/courier/deliveries'] ?? const <String>[]) {
    if (!answer.startsWith('200 ')) continue;
    final Json data =
        (jsonDecode(answer.substring(4)) as Json)['data']! as Json;
    for (final Object? d in data['deliveries']! as List<Object?>) {
      final Json delivery = d! as Json;
      final Json flags = delivery['flags']! as Json;
      final Json payment = delivery['payment']! as Json;
      final List<String> marks = <String>[
        for (final MapEntry<String, Object?> f in flags.entries)
          if (f.value == true) f.key,
      ];
      (out['${delivery['state']} ${delivery['confirmation']} '
                  '${payment['method']} $marks'] ??=
              <String>{})
          .add(const JsonEncoder.withIndent('  ').convert(delivery));
    }
  }
  return out;
}

void _same(String what, String real, String fake) {
  if (real == fake) return;
  final List<String> x = real.split('\n');
  final List<String> y = fake.split('\n');
  fail(
    '$what (- the real server, + the fake):\n'
    '${x.where((String l) => !y.contains(l)).map((String l) => '- $l').join('\n')}\n'
    '${y.where((String l) => !x.contains(l)).map((String l) => '+ $l').join('\n')}\n'
    'in: $real',
  );
}
