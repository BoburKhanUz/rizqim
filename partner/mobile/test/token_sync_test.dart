import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_partner/src/platform/token_sync.dart';

import 'support/harness.dart';

Future<FakePartnerServer> signedInServer() async {
  final FakePartnerServer server = FakePartnerServer();
  await server.sendCode('+998901112233');
  await server.verifyCode(
    phone: '+998901112233',
    code: server.code,
    device: const PartnerDevice(),
  );
  server.calls.clear();
  return server;
}

int uploads(FakePartnerServer server) =>
    server.calls.where((String s) => s == 'registerPushToken').length;

void main() {
  test('the token is uploaded at every app start, changed or not', () async {
    final FakePartnerServer server = await signedInServer();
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
      final FakePartnerServer server = await signedInServer();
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
      final FakePartnerServer server = FakePartnerServer();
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
    final FakePartnerServer server = await signedInServer();
    final TokenSync sync = TokenSync(server: server, push: FakePush());
    server.failNext = const ApiException(message: "Serverga ulanib bo'lmadi.");
    await sync.start();
    expect(sync.sent, isFalse);
    await sync.resumed();
    expect(sync.sent, isTrue);
    expect(uploads(server), 2);
    sync.dispose();
  });

  test('push off: nothing happens and nothing throws', () async {
    final FakePartnerServer server = await signedInServer();
    final Harness h = Harness(server: server);
    final TokenSync sync = TokenSync(server: server, push: h.services.push);
    await sync.start();
    await sync.resumed();
    expect(sync.token, isNull);
    expect(uploads(server), 0);
    sync.dispose();
  });
}
