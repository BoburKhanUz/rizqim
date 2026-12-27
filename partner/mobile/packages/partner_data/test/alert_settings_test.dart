import 'dart:async';

import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

import 'support/wait.dart';

/// Changes of the person's own alarm whose answer never came: the server has them or not, and until the app has read it
/// again it must not say either.
void main() {
  late FakePartnerServer server;
  late PartnerData data;

  setUp(() async {
    server = FakePartnerServer();
    // Somebody else hears the branch too: the server lets Ali switch off
    server.devices['other'] = FakeDevice('other', 32, server.now)
      ..pushToken = 'push-of-nodira';
    data = server.data();
    addTearDown(data.dispose);
    await server.signIn(data, pushToken: 'push-of-ali');
  });

  Future<void> away() =>
      data.alertSettings.awayFor(const Duration(hours: 2)).then((_) {});
  Future<void> lost(Future<void> request) =>
      expectLater(request, throwsA(isA<PartnerException>()));

  test('a lost answer: not known, and read again at once', () async {
    expect(data.alertSettings.unsure, isFalse);
    server.fault('/me/order-alert-away', kind: FaultKind.lostAnswer);
    await lost(away());
    expect(data.alertSettings.unsure, isTrue);
    await settled(server);
    // "Not at work" did go on
    expect(data.session.bootstrap!.awayUntil, isNotNull);
    expect(data.alertSettings.unsure, isFalse);
  });

  test('not known for as long as nothing could be read; the screens are told '
      'when it begins and when it ends', () async {
    final List<bool> told = <bool>[];
    data.session.changes.listen((_) => told.add(data.alertSettings.unsure));
    server
      ..fault('/me/order-alert-away', kind: FaultKind.lostAnswer)
      ..fault('/bootstrap', kind: FaultKind.status, times: -1);
    await lost(away());
    await settled(server);
    expect(data.alertSettings.unsure, isTrue);
    expect(told, contains(true));
    server.faults.clear();
    // Due since: not only after the five minutes of an ordinary bootstrap
    await data.onPush(const <Object?, Object?>{'type': 'order_alert'});
    await settled(server);
    expect(data.alertSettings.unsure, isFalse);
    expect(told.last, isFalse);
    expect(data.session.bootstrap!.awayUntil, isNotNull);
  });

  test('the list alone is not enough: the shell shows the bootstrap', () async {
    server
      ..fault('/me/order-alert-away', kind: FaultKind.lostAnswer)
      ..fault('/bootstrap', kind: FaultKind.status, times: -1);
    await lost(away());
    expect((await data.alertSettings.load()).awayUntil, isNotNull);
    expect(data.session.bootstrap!.awayUntil, isNull);
    expect(data.alertSettings.unsure, isTrue);
  });

  test('a read that began before the change says nothing about it', () async {
    final Completer<void> gate = Completer<void>();
    server.fault('/bootstrap', kind: FaultKind.stale, gate: gate);
    final Future<void> old = data.refresh();
    await settled(server);
    server
      ..fault('/me/order-alert-away', kind: FaultKind.lostAnswer)
      ..fault('/bootstrap', kind: FaultKind.status, times: -1);
    await lost(away());
    gate.complete();
    await old;
    await settled(server);
    expect(data.session.bootstrap!.awayUntil, isNull);
    expect(data.alertSettings.unsure, isTrue);
  });

  test('a refusal and a limit are answers: nothing is in doubt', () async {
    server.devices.remove('other');
    await lost(away());
    expect(data.alertSettings.unsure, isFalse);
    server.fault('/me/order-alert-away', kind: FaultKind.status, status: 429);
    await lost(away());
    expect(data.alertSettings.unsure, isFalse);
  });

  test('the next person begins without a doubt', () async {
    server
      ..fault('/me/order-alert-away', kind: FaultKind.lostAnswer)
      ..fault('/bootstrap', kind: FaultKind.status, times: 1);
    await lost(away());
    await data.session.signOut();
    expect(data.alertSettings.unsure, isFalse);
  });

  test('one choice changes one line of the list the server has now', () async {
    server.addBranch(id: 13);
    server.staff[31]!
      ..branchId = null
      ..modes[13] = 'escalation';
    await data.alertSettings.load();
    // The same person, meanwhile, on another phone
    server.staff[31]!.modes[null] = 'escalation';
    final AlertPreferences p = await data.alertSettings.setMode(13, 'ring');
    expect(server.staff[31]!.modes, <int?, String>{
      null: 'escalation',
      13: 'ring',
    });
    expect(p.subscriptions, hasLength(2));
    await data.alertSettings.setMode(13, null);
    expect(server.staff[31]!.modes, <int?, String>{null: 'escalation'});
  });

  test('a branch the person left goes out of the list: the server refuses the '
      'whole of it for that', () async {
    server.staff[31]!.modes[99] = 'off';
    await data.alertSettings.setMode(null, 'escalation', branches: <int>{12});
    expect(server.staff[31]!.modes, <int?, String>{null: 'escalation'});
  });

  test('the list that did not come: nothing was sent, nothing is in '
      'doubt', () async {
    server.fault('alert-subscriptions', method: 'GET');
    await lost(data.alertSettings.setMode(null, 'off'));
    expect(server.requestsTo('alert-subscriptions', method: 'PUT'), isEmpty);
    expect(data.alertSettings.unsure, isFalse);
  });
}
