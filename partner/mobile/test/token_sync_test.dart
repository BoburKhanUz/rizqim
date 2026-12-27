import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_partner/src/platform/token_sync.dart';

import 'support/harness.dart';

Future<DemoPartnerServer> signedInServer() async {
  final DemoPartnerServer server = DemoPartnerServer();
  await server.sendCode('+998901112233');
  await server.verifyCode(
    phone: '+998901112233',
    code: server.code,
    device: const PartnerDevice(),
  );
  server.calls.clear();
  return server;
}

int uploads(DemoPartnerServer server) =>
    server.calls.where((String s) => s == 'registerPushToken').length;

/// Fails, or waits, for as long as it is told to.
class _Slow extends DemoPartnerServer {
  ApiException? failure;
  Completer<void>? gate;
  final List<String> given = <String>[];

  static Future<_Slow> signedIn() async {
    final _Slow server = _Slow();
    await server.sendCode('+998901112233');
    await server.verifyCode(
      phone: '+998901112233',
      code: server.code,
      device: const PartnerDevice(),
    );
    return server;
  }

  @override
  Future<void> registerPushToken(String token) async {
    given.add(token);
    await gate?.future;
    if (failure case final ApiException e) throw e;
    await super.registerPushToken(token);
  }
}

void main() {
  test('the token is uploaded at every app start, changed or not', () async {
    final DemoPartnerServer server = await signedInServer();
    final FakePush push = FakePush();
    // three starts of the app with the same token: the server is told three times (it may have lost the token,
    // or blocked the install and wait for it to come back)
    for (int start = 1; start <= 3; start++) {
      final TokenSync sync = TokenSync(server: server, push: push);
      await sync.start();
      expect(uploads(server), start);
      expect(sync.sent, isTrue);
      sync.dispose();
    }
    expect(server.pushToken, push.value);
  });

  test(
    'on resume the token is uploaded when it changed, and only then',
    () async {
      final DemoPartnerServer server = await signedInServer();
      final FakePush push = FakePush();
      final TokenSync sync = TokenSync(server: server, push: push);
      await sync.start();
      await sync.resumed();
      await sync.resumed();
      expect(uploads(server), 1);
      // Firebase replaced the token while the app was in the background and its event was missed
      push.value = 'rotated-token-0123456789';
      await sync.resumed();
      expect(uploads(server), 2);
      expect(server.pushToken, 'rotated-token-0123456789');
      expect(sync.token, 'rotated-token-0123456789');
      // the event itself, with the app open
      push.changes.add('rotated-again-0123456789');
      await Future<void>.delayed(Duration.zero);
      await Future<void>.delayed(Duration.zero);
      expect(uploads(server), 3);
      expect(server.pushToken, 'rotated-again-0123456789');
      expect(sync.sent, isTrue);
      sync.dispose();
    },
  );

  test(
    'signed out nothing is uploaded; the sign-in carries the token',
    () async {
      final DemoPartnerServer server = DemoPartnerServer();
      final FakePush push = FakePush();
      final TokenSync sync = TokenSync(server: server, push: push);
      await sync.start();
      await sync.resumed();
      expect(uploads(server), 0);
      expect(sync.sent, isFalse);
      await server.sendCode('+998901112233');
      await server.verifyCode(
        phone: '+998901112233',
        code: server.code,
        device: PartnerDevice(pushToken: sync.token),
      );
      await sync.signedIn(sentToken: sync.token);
      expect(sync.sent, isTrue);
      expect(uploads(server), 0);
      // a sign-in that went without the token (Firebase had none yet) is followed by an upload
      sync.signedOut();
      expect(sync.sent, isFalse);
      await sync.signedIn(sentToken: null);
      expect(uploads(server), 1);
      expect(sync.sent, isTrue);
      sync.dispose();
    },
  );

  test('an upload that failed is tried again on the next resume', () async {
    final DemoPartnerServer server = await signedInServer();
    final TokenSync sync = TokenSync(server: server, push: FakePush());
    server.failNext = const ApiException(message: "Serverga ulanib bo'lmadi.");
    await sync.start();
    expect(sync.sent, isFalse);
    await sync.resumed();
    expect(sync.sent, isTrue);
    expect(uploads(server), 2);
    sync.dispose();
  });

  group('while the app stays in front', () {
    test(
      'tried again after good reads, the pauses grow; then no more',
      () async {
        final _Slow server = await _Slow.signedIn();
        final TokenSync sync = TokenSync(
          server: server,
          push: FakePush(),
          pauses: const Backoff(
            initial: Duration(seconds: 10),
            maxDelay: Duration(seconds: 40),
            jitter: 0,
          ),
        );
        server.failure = const ApiException(message: '500', statusCode: 500);
        await sync.start();
        expect(sync.missing, isTrue);
        final List<int> at = <int>[];
        for (int second = 0; second <= 150; second += 5) {
          final int before = server.given.length;
          await sync.answered(Duration(seconds: second));
          if (server.given.length > before) at.add(second);
        }
        expect(at, <int>[0, 10, 30, 70, 110, 150]);
        server.failure = null;
        await sync.answered(const Duration(seconds: 190));
        expect(sync.sent, isTrue);
        expect(sync.missing, isFalse);
        final int all = server.given.length;
        await sync.answered(const Duration(hours: 1));
        expect(server.given.length, all);
        sync.dispose();
      },
    );

    test('the wait the server asked for is kept', () async {
      final _Slow server = await _Slow.signedIn();
      final TokenSync sync = TokenSync(server: server, push: FakePush());
      server.failure = const ApiException(
        message: '429',
        statusCode: 429,
        retryAfter: Duration(minutes: 7),
      );
      await sync.start();
      server.failure = null;
      await sync.answered(const Duration(minutes: 1));
      await sync.answered(const Duration(minutes: 7));
      expect(sync.sent, isFalse);
      await sync.answered(const Duration(minutes: 8));
      expect(sync.sent, isTrue);
      sync.dispose();
    });

    test('a token replaced while the older one is on its way: the server ends '
        'with the new one', () async {
      final _Slow server = await _Slow.signedIn();
      final FakePush push = FakePush();
      final TokenSync sync = TokenSync(server: server, push: push);
      final Completer<void> gate = server.gate = Completer<void>();
      unawaited(sync.start());
      await pumpEventQueue();
      push.changes.add('rotated-token-0123456789');
      await pumpEventQueue();
      expect(server.given, hasLength(1));
      expect(sync.sent, isFalse);
      gate.complete();
      await pumpEventQueue();
      expect(server.given.last, 'rotated-token-0123456789');
      expect(sync.sent, isTrue);
      sync.dispose();
    });

    test('an answer for the session before says nothing of this one', () async {
      final _Slow server = await _Slow.signedIn();
      final TokenSync sync = TokenSync(server: server, push: FakePush());
      final Completer<void> gate = server.gate = Completer<void>();
      unawaited(sync.start());
      await pumpEventQueue();
      sync.signedOut();
      gate.complete();
      await pumpEventQueue();
      expect(sync.sent, isFalse);
      server.gate = null;
      await sync.signedIn(sentToken: null);
      expect(server.given, hasLength(2));
      expect(sync.sent, isTrue);
      sync.dispose();
    });
  });

  test('push off: nothing happens and nothing throws', () async {
    final DemoPartnerServer server = await signedInServer();
    final Harness h = Harness(server: server);
    final TokenSync sync = TokenSync(server: server, push: h.services.push);
    await sync.start();
    await sync.resumed();
    expect(sync.token, isNull);
    expect(uploads(server), 0);
    sync.dispose();
  });
}
