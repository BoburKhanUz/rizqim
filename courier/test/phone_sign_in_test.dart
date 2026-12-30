import 'dart:async';

import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_courier/src/features/login/phone_input.dart';
import 'package:rizqim_courier/src/features/login/phone_sign_in.dart';
import 'package:rizqim_courier/src/shell/wait.dart';

import 'support/harness.dart';

const String _phone = '+998901112233';

class _Case {
  _Case({String account = 'staff', String type = 'courier'}) {
    server
      ..addCourier()
      ..addCourier(id: botir)
      ..onUnhandled = login.call;
    flow = PhoneSignInFlow(
      remote: server.client(clock: () => server.now).auth.remote,
      account: account,
      device: () async => PhoneLoginDevice(type: type, uuid: 'kept-uuid'),
      onSignedIn: (PhoneSignIn s) async => signedIn.add(s),
      clock: () => server.now,
    );
    addTearDown(flow.dispose);
  }

  final FakeCourierServer server = FakeCourierServer();
  late final FakePhoneLogin login = FakePhoneLogin(server);
  late final PhoneSignInFlow flow;
  final List<PhoneSignIn> signedIn = <PhoneSignIn>[];

  int asked(String step) =>
      login.sent.where((Map<String, Object?> m) => m['step'] == step).length;
}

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

  test(
    'phone, code, in: the account kind and the device are the app\'s to say',
    () async {
      final _Case c = _Case(account: 'staff', type: 'partner_mobile');
      await c.flow.sendCode(_phone);
      expect(c.flow.step, PhoneSignInStep.code);
      expect(c.flow.phone, _phone);
      await c.flow.verify('123456');
      expect(c.signedIn.single.userId, sardor);
      expect(c.login.sent.last['account'], 'staff');
      expect(c.login.sent.last['device'], <String, Object?>{
        'type': 'partner_mobile',
        'uuid': 'kept-uuid',
      });
    },
  );

  test('a number that is not an Uzbek one is not sent', () async {
    final _Case c = _Case();
    await c.flow.sendCode('+99890111');
    expect(c.flow.step, PhoneSignInStep.phone);
    expect(c.flow.problem, SignInProblem.phoneInvalid);
    expect(c.login.sent, isEmpty);
  });

  test('429: nothing is sent until the time the server named', () async {
    final _Case c = _Case();
    c.login.answers['send-code'] = FakePhoneLogin.refusal(
      429,
      null,
      headers: const <String, String>{'retry-after': '95'},
    );
    await c.flow.sendCode(_phone);
    expect(c.flow.step, PhoneSignInStep.phone);
    expect(c.flow.problem, SignInProblem.tooMany);
    expect(c.flow.sendWait, const Duration(seconds: 95));

    c.login.answers.clear();
    c.server.advance(const Duration(seconds: 94));
    await c.flow.sendCode(_phone);
    expect(
      c.asked('send-code'),
      1,
      reason: 'a press during the wait is not sent',
    );

    c.server.advance(const Duration(seconds: 1));
    expect(c.flow.sendWait, isNull);
    await c.flow.sendCode(_phone);
    expect(c.flow.step, PhoneSignInStep.code);
    expect(c.flow.problem, isNull);
  });

  test(
    '429 without a time waits a minute; on the code it holds the code only',
    () async {
      final _Case c = _Case();
      await c.flow.sendCode(_phone);
      c.login.answers['verify'] = FakePhoneLogin.refusal(429, null);
      await c.flow.verify('123456');
      expect(c.flow.step, PhoneSignInStep.code);
      expect(c.flow.problem, SignInProblem.tooMany);
      expect(c.flow.verifyWait, const Duration(minutes: 1));
      await c.flow.verify('123456');
      expect(c.asked('verify'), 1);
    },
  );

  test('a new code can be asked for after a minute', () async {
    final _Case c = _Case();
    await c.flow.sendCode(_phone);
    expect(c.flow.sendWait, const Duration(minutes: 1));
    await c.flow.resend();
    expect(c.asked('send-code'), 1);
    c.server.advance(const Duration(minutes: 1));
    await c.flow.resend();
    expect(c.asked('send-code'), 2);
  });

  test(
    'back and on with the same number goes to the code that was sent',
    () async {
      final _Case c = _Case();
      await c.flow.sendCode(_phone);
      c.flow.back();
      expect(c.flow.step, PhoneSignInStep.phone);
      await c.flow.sendCode(_phone);
      expect(c.flow.step, PhoneSignInStep.code);
      expect(c.asked('send-code'), 1);

      // another number is the server's to judge
      c.flow.back();
      await c.flow.sendCode('+998907654321');
      expect(c.asked('send-code'), 2);
    },
  );

  test('a wrong code can be typed again', () async {
    final _Case c = _Case();
    await c.flow.sendCode(_phone);
    await c.flow.verify('000000');
    expect(c.flow.problem, SignInProblem.codeWrong);
    expect(c.flow.step, PhoneSignInStep.code);
    await c.flow.verify('123456');
    expect(c.signedIn, hasLength(1));
  });

  test(
    'a number that is nobody\'s, a platform account and a block are told apart',
    () async {
      final _Case c = _Case();
      for (final (String reason, SignInProblem problem)
          in <(String, SignInProblem)>[
            ('staff_account_not_found', SignInProblem.notStaff),
            ('platform_account', SignInProblem.platformAccount),
            ('account_blocked', SignInProblem.blocked),
          ]) {
        c.login.answers['verify'] = FakePhoneLogin.refusal(403, reason);
        c.server.advance(const Duration(minutes: 2));
        await c.flow.sendCode(_phone);
        await c.flow.verify('123456');
        expect(c.flow.problem, problem);
        expect(c.flow.step, PhoneSignInStep.phone);
        expect(c.flow.phone, _phone, reason: 'the screen names the number');
      }
    },
  );

  test('several accounts: the chosen one signs in', () async {
    final _Case c = _Case();
    c.login.accounts = <int>[sardor, botir];
    await c.flow.sendCode(_phone);
    await c.flow.verify('123456');
    expect(c.flow.step, PhoneSignInStep.account);
    expect(c.flow.accounts.map((PhoneAccount a) => a.store?.name), <String>[
      'Oqtepa Lavash',
      'Bellissimo',
    ]);
    await c.flow.select(c.flow.accounts.last);
    expect(c.signedIn.single.userId, botir);
    expect(c.login.sent.last['selection_token'], 'pick-1');
  });

  test(
    'a choice that is no longer valid starts again with a new code',
    () async {
      final _Case c = _Case();
      c.login.accounts = <int>[sardor, botir];
      await c.flow.sendCode(_phone);
      await c.flow.verify('123456');
      c.login.answers['select-account'] = FakePhoneLogin.refusal(
        422,
        'selection_invalid',
      );
      await c.flow.select(c.flow.accounts.first);
      expect(c.flow.step, PhoneSignInStep.phone);
      expect(c.flow.problem, SignInProblem.choiceExpired);

      // the old code is spent: the same number gets a new one, not the code screen
      c.server.advance(const Duration(minutes: 1));
      await c.flow.sendCode(_phone);
      expect(c.asked('send-code'), 2);
    },
  );

  test('a chosen account that is blocked is no late choice', () async {
    final _Case c = _Case();
    c.login.accounts = <int>[sardor, botir];
    c.server.block(botir);
    await c.flow.sendCode(_phone);
    await c.flow.verify('123456');
    await c.flow.select(c.flow.accounts.last);
    expect(c.flow.problem, SignInProblem.blocked);
    expect(c.flow.step, PhoneSignInStep.phone);
    expect(c.signedIn, isEmpty);
  });

  test('no connection: said, and the same press works later', () async {
    final _Case c = _Case();
    c.server.offline = true;
    await c.flow.sendCode(_phone);
    expect(c.flow.problem, SignInProblem.network);
    expect(c.flow.sendWait, isNull);
    c.server.offline = false;
    await c.flow.sendCode(_phone);
    expect(c.flow.step, PhoneSignInStep.code);
  });

  test('an outdated app is told where the new one is', () async {
    final _Case c = _Case();
    await c.flow.sendCode(_phone);
    c.login.answers['verify'] = FakePhoneLogin.refusal(
      426,
      'app_outdated',
      data: const <String, Object?>{
        'current': '0.1.0+1',
        'minimum': '0.2.0+3',
        'url': 'https://example.uz/kuryer.apk',
      },
    );
    await c.flow.verify('123456');
    expect(c.flow.outdated!.url, 'https://example.uz/kuryer.apk');
    c.flow.back();
    expect(c.flow.outdated, isNull);
  });

  test('two quick presses are one request', () async {
    final _Case c = _Case();
    await c.flow.sendCode(_phone);
    final Completer<void> gate = Completer<void>();
    c.server.fault('/verify', kind: FaultKind.slow, gate: gate);
    final Future<void> first = c.flow.verify('123456');
    final Future<void> second = c.flow.verify('123456');
    gate.complete();
    await Future.wait(<Future<void>>[first, second]);
    expect(
      c.server.requests.where(
        (RequestOptions o) => o.uri.path.endsWith('/verify'),
      ),
      hasLength(1),
    );
    expect(c.signedIn, hasLength(1));
  });

  test(
    'the number is grouped as it is typed; a pasted or filled-in one too',
    () {
      expect(PhoneInput.format('901112233'), '90 111 22 33');
      expect(PhoneInput.format('90 1'), '90 1');
      expect(PhoneInput.format('+998 90 111-22-33'), '90 111 22 33');
      expect(PhoneInput.format('998901112233'), '90 111 22 33');
      expect(PhoneInput.format('9011122334455'), '90 111 22 33');
      expect(PhoneInput.format('998'), '99 8', reason: 'a number may start so');
      expect(PhoneInput.full('90 111 22 33'), _phone);
    },
  );
}
