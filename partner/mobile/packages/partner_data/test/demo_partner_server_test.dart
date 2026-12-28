import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

Future<DemoPartnerServer> signedIn({DateTime Function()? clock}) async {
  final DemoPartnerServer server = DemoPartnerServer(clock: clock);
  await server.sendCode('+998 90 000 00 00');
  await server.verifyCode(
    phone: '+998900000000',
    code: server.code,
    device: const PartnerDevice(),
  );
  return server;
}

Matcher refused(int? status, [String? reason]) => throwsA(
  isA<ApiException>()
      .having((ApiException e) => e.statusCode, 'status', status)
      .having((ApiException e) => e.reason, 'reason', reason),
);

void main() {
  test('sign-in needs the code that was sent to that phone', () async {
    final DemoPartnerServer server = DemoPartnerServer();
    expect(server.isFake, isTrue);
    expect(server.deviceUuid, isNull);
    Future<PartnerSignIn> verify(String phone, String code) =>
        server.verifyCode(
          phone: phone,
          code: code,
          device: const PartnerDevice(pushToken: 'token-1'),
        );
    await expectLater(
      verify('+998900000000', server.code),
      refused(422, 'code_invalid'),
    );
    await expectLater(server.sendCode('12345'), refused(422));
    await server.sendCode('+998900000000');
    await expectLater(
      verify('+998900000000', '00000'),
      refused(422, 'code_invalid'),
    );
    await expectLater(
      verify('+998900000001', server.code),
      refused(422, 'code_invalid'),
    );
    final PartnerSignIn result = await verify(
      '+998 (90) 000-00-00',
      server.code,
    );
    expect(result.deviceUuid, DemoPartnerServer.fakeDeviceUuid);
    expect(server.deviceUuid, result.deviceUuid);
    expect(server.pushToken, 'token-1');
    // a code works once
    await expectLater(
      verify('+998900000000', server.code),
      refused(422, 'code_invalid'),
    );
    await server.signOut();
    expect(server.deviceUuid, isNull);
    await expectLater(server.requestTest(), refused(401));
  });

  test('"Ko\'rdim" is refused for an alert that needs a decision', () async {
    final DemoPartnerServer server = await signedIn();
    final OpenAlert accept = server.open();
    final OpenAlert seen = server.open(kind: 'seen', shortCode: 'B7');
    server.open(branchId: 2);
    expect(await server.openAlerts(branchId: 1), hasLength(2));
    await expectLater(
      server.ack(accept.id),
      refused(422, PartnerReason.decisionRequired),
    );
    await server.ack(seen.id);
    await server.ack(seen.id);
    expect((await server.openAlerts(branchId: 1)).single.id, accept.id);
    await expectLater(server.ack(999), refused(404));
    await server.mute(accept.id);
    expect(server.muted, <int>{accept.id});
  });

  test(
    'receipts: at most 50 a call, a repeated batch changes nothing',
    () async {
      final DemoPartnerServer server = await signedIn();
      ReceiptItem item(int seq) => ReceiptItem(
        alertId: 1,
        seq: seq,
        receivedAt: DateTime.utc(2027),
        shown: true,
        priority: 'high',
        dnd: false,
      );
      final List<ReceiptItem> batch = <ReceiptItem>[
        for (int i = 1; i <= 50; i++) item(i),
      ];
      await server.sendReceipts(channelEnabled: true, items: batch);
      final ServerTime? time = await server.sendReceipts(
        channelEnabled: false,
        items: batch,
      );
      expect(time!.source, ServerTime.field);
      expect(time.time.isUtc, isTrue);
      expect(server.receipts, hasLength(50));
      expect(server.channelEnabled, isFalse);
      await expectLater(
        server.sendReceipts(
          channelEnabled: true,
          items: <ReceiptItem>[...batch, item(51)],
        ),
        refused(422),
      );
    },
  );

  test('away: seven days at most, never the last listener', () async {
    DateTime now = DateTime.utc(2027, 1, 1, 12);
    final DemoPartnerServer server = await signedIn(clock: () => now);
    await expectLater(
      server.setAway(now.add(const Duration(days: 7, minutes: 1))),
      refused(422),
    );
    await server.setAway(now.add(const Duration(days: 7)));
    expect(server.awayUntil, isNotNull);
    await server.setAway(null);
    expect(server.awayUntil, isNull);
    server.lastListener = true;
    await expectLater(
      server.setAway(now.add(const Duration(hours: 1))),
      refused(409, PartnerReason.lastListener),
    );
    await expectLater(
      server.setAwayFor(const Duration(hours: 1)),
      refused(409, PartnerReason.lastListener),
    );
    // coming back is always allowed
    await server.setAway(null);
    server.lastListener = false;
    expect(
      await server.setAwayFor(const Duration(hours: 1)),
      now.add(const Duration(hours: 1)),
    );
    await expectLater(
      server.setAwayFor(const Duration(days: 7, minutes: 1)),
      refused(422),
    );
    now = now.add(const Duration(days: 1));
  });

  test('the test alert: six an hour', () async {
    DateTime now = DateTime.utc(2027, 1, 1, 12);
    final DemoPartnerServer server = await signedIn(clock: () => now);
    for (int i = 0; i < 6; i++) {
      expect(await server.requestTest(), 0, reason: 'no push token yet');
    }
    await expectLater(server.requestTest(), refused(429));
    now = now.add(const Duration(hours: 1));
    await server.registerPushToken('t');
    expect(await server.requestTest(), 1);
    await server.confirmTest();
    expect(server.testConfirmedAt, now);
  });

  test('subscriptions are stored as sent', () async {
    final DemoPartnerServer server = await signedIn();
    expect(await server.subscriptions(), isEmpty);
    const List<AlertSubscription> mine = <AlertSubscription>[
      AlertSubscription(mode: 'ring'),
      AlertSubscription(branchId: 2, mode: 'off'),
    ];
    expect(await server.saveSubscriptions(mine), mine);
    expect(await server.subscriptions(), mine);
  });

  test('the last listener cannot switch the alarm off, and nothing '
      'changes', () async {
    final DemoPartnerServer server = await signedIn();
    const List<AlertSubscription> on = <AlertSubscription>[
      AlertSubscription(mode: 'ring'),
    ];
    await server.saveSubscriptions(on);
    server.lastListener = true;
    await expectLater(
      server.saveSubscriptions(const <AlertSubscription>[
        AlertSubscription(branchId: 1, mode: 'off'),
      ]),
      refused(409, PartnerReason.lastListener),
    );
    expect(await server.subscriptions(), on);
    const List<AlertSubscription> later = <AlertSubscription>[
      AlertSubscription(mode: 'escalation'),
    ];
    expect(await server.saveSubscriptions(later), later);
  });

  test('a failure set for the next call happens once', () async {
    final DemoPartnerServer server = await signedIn();
    server.failNext = const ApiException(message: 'x');
    await expectLater(server.subscriptions(), refused(null));
    expect(await server.subscriptions(), isEmpty);
  });

  test(
    'the push payloads are the frozen shapes of 6.3 and carry no customer',
    () async {
      final DemoPartnerServer server = await signedIn(
        clock: () => DateTime.utc(2027, 1, 1, 12),
      );
      final OpenAlert alert = server.open();
      final Map<String, String> ring = server.ringPayload(alert);
      expect(ring.keys.toSet(), <String>{
        'type',
        'event',
        'alert_id',
        'seq',
        'order_uuid',
        'short_code',
        'store_id',
        'branch_id',
        'kind',
        'title',
        'body',
        'sent_at',
      });
      expect(ring['type'], 'order_alert');
      expect(ring['seq'], '1');
      expect(server.ringPayload(alert)['seq'], '2');
      expect(server.stopPayload(alert).keys.toSet(), <String>{
        'type',
        'event',
        'alert_id',
        'reason',
        'title',
        'body',
      });
      final Map<String, String> test = server.testPayload();
      expect(test.keys.toSet(), <String>{
        'type',
        'event',
        'seq',
        'title',
        'body',
      });
      expect(server.testPayload()['seq'], '2');
      final String all = <Map<String, String>>[
        ring,
        server.stopPayload(alert),
        test,
      ].join().toLowerCase();
      for (final String word in <String>[
        'phone',
        'address',
        'customer',
        '+998',
        'total',
      ]) {
        expect(all, isNot(contains(word)));
      }
    },
  );
}
