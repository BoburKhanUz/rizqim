import 'dart:async';

import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

import 'support/wait.dart';

void main() {
  late FakePartnerServer server;
  late PartnerData data;
  late FakeDish lagman;
  late FakeDish pizza;

  StopListRepository list() => data.stopList;
  Iterable<String> stopped() => list().entries.map((StopEntry e) => e.name);

  setUp(() async {
    server = FakePartnerServer();
    lagman = server.addDish("Lag'mon");
    pizza = server.addDish('Pitsa', variants: <String>['Kichik', 'Katta']);
    data = server.data();
    addTearDown(data.dispose);
    await server.signIn(data);
    await settled(server);
  });

  Future<void> show([int branch = 12]) async {
    list().show(branch);
    await settled(server);
  }

  test('is read only for the branch on the screen', () async {
    expect(server.requestsTo('/owner/stop-list'), isEmpty);
    await data.refresh();
    expect(server.requestsTo('/owner/stop-list'), isEmpty);
    await show();
    expect(list().loaded, isTrue);
    expect(list().menu.map((MenuDish d) => d.name), <String>[
      "Lag'mon",
      'Pitsa',
    ]);
    list().hide();
    final int asked = server.requestsTo('/owner/').length;
    server.markChanged();
    await data.onPush(<String, Object?>{'type': 'order_alert'});
    await settled(server);
    expect(server.requestsTo('/owner/').length, asked);
    // Seen again: what was known is there at once, and it is read
    server.stop(StopSubject.product, lagman.id);
    list().show(12);
    expect(list().loaded, isTrue);
    await settled(server);
    expect(stopped(), <String>["Lag'mon"]);
  });

  test('another branch: nothing of the first one is shown for it', () async {
    server
      ..addBranch(id: 13, name: 'Yunusobod')
      ..stop(StopSubject.product, lagman.id, branchId: 12);
    final PartnerData owner = server.data();
    addTearDown(owner.dispose);
    await server.signIn(owner, staffId: 30);
    owner.stopList.show(12);
    await settled(server);
    expect(owner.stopList.entries, hasLength(1));
    owner.stopList.show(13);
    expect(owner.stopList.loaded, isFalse);
    expect(owner.stopList.entries, isEmpty);
    await settled(server);
    expect(owner.stopList.loaded, isTrue);
    expect(owner.stopList.entries, isEmpty);
  });

  test('an answer about the branch that is not on the screen any more is '
      'dropped', () async {
    server
      ..addBranch(id: 13, name: 'Yunusobod')
      ..stop(StopSubject.product, lagman.id, branchId: 12);
    final PartnerData owner = server.data();
    addTearDown(owner.dispose);
    await server.signIn(owner, staffId: 30);
    final Completer<void> gate = Completer<void>();
    server.fault('/owner/stop-list', kind: FaultKind.stale, gate: gate);
    owner.stopList.show(12);
    await settled(server);
    owner.stopList.show(13);
    await settled(server);
    final List<int> shown = <int>[];
    owner.stopList.changes.listen(
      (_) => shown.add(owner.stopList.entries.length),
    );
    gate.complete();
    await settled(server);
    expect(shown, isNot(contains(1)));
    expect(owner.stopList.entries, isEmpty);
  });

  test('off and on again', () async {
    await show();
    final StopEntry e = await list().stop(StopSubject.product, lagman.id);
    expect(e.until, isNull);
    expect(list().stopOf(StopSubject.product, lagman.id)!.id, e.id);
    expect(server.stops.values.single.subjectId, lagman.id);
    await list().resume(e);
    expect(list().entries, isEmpty);
    expect(server.stops, isEmpty);
  });

  test('a size alone; one that is stopped already gets the new time', () async {
    await show();
    final int size = pizza.variants.last.id;
    await list().stop(StopSubject.variant, size);
    final DateTime until = server.now.add(const Duration(hours: 1));
    final StopEntry e = await list().stop(
      StopSubject.variant,
      size,
      until: until,
    );
    expect(e.until, until);
    expect(list().entries, hasLength(1));
    expect(list().stopOf(StopSubject.product, pizza.id), isNull);
  });

  test('what the till stopped is seen: who, why, until when', () async {
    await show();
    final DateTime until = server.now.add(const Duration(hours: 2));
    server.stop(
      StopSubject.ingredient,
      900,
      name: 'Pishloq',
      by: 32,
      reason: 'tugadi',
      until: until,
    );
    await data.refresh();
    final StopEntry e = list().entries.single;
    expect(e.type, StopSubject.ingredient);
    expect(
      (e.name, e.by, e.reason, e.until),
      ('Pishloq', 'Nodira', 'tugadi', until),
    );
  });

  test('a dish that cannot be made is told with what it lacks', () async {
    lagman.needs.add(900);
    pizza.oneOf.addAll(<int>[701, 702]);
    final FakeDish set = server.addDish('Kompleks')..parts.add(lagman.id);
    server
      ..stop(StopSubject.ingredient, 900, name: "Go'sht")
      ..stop(StopSubject.modifier, 701, name: 'Pishloq');
    await show();
    Iterable<String> causes(FakeDish d) =>
        list().causesOf(d.id).map((StopEntry e) => e.name);
    expect(causes(lagman), <String>["Go'sht"]);
    expect(causes(set), <String>["Go'sht"]);
    expect(causes(pizza), isEmpty);
    expect(list().stopOf(StopSubject.product, lagman.id), isNull);
    server.stop(StopSubject.modifier, 702, name: 'Zaytun');
    await data.refresh();
    expect(causes(pizza), <String>['Zaytun', 'Pishloq']);
    await list().resume(
      list().entries.singleWhere((StopEntry e) => e.name == "Go'sht"),
    );
    await settled(server);
    expect(causes(set), isEmpty);
    // The dish of the entry is not among what it closes
    final StopEntry own = await list().stop(StopSubject.product, lagman.id);
    expect(own.closes, <int>[set.id]);
  });

  test('live: a change of the till is read at once', () async {
    final FakePartnerLive live = server.live();
    final PartnerData phone = server.data(live: live);
    addTearDown(phone.dispose);
    await server.signIn(phone, staffId: 32);
    phone.stopList.show(12);
    await settled(server);
    server.stop(StopSubject.product, lagman.id);
    await settled(server);
    expect(phone.stopList.entries, hasLength(1));
  });

  test(
    'taken off by somebody else meanwhile: that is what was wanted',
    () async {
      await show();
      final StopEntry e = await list().stop(StopSubject.product, lagman.id);
      server.stops.clear();
      await list().resume(e);
      expect(list().entries, isEmpty);
    },
  );

  test('no connection: nothing changes and nothing is queued', () async {
    await show();
    server.offline = true;
    await expectLater(
      list().stop(StopSubject.product, lagman.id),
      throwsA(isA<PartnerException>()),
    );
    await settled(server);
    expect(list().isUnsure(StopSubject.product, lagman.id), isTrue);
    final int asked = server.requestsTo('/stop-list', method: 'POST').length;
    server.offline = false;
    await data.refresh();
    expect(server.requestsTo('/stop-list', method: 'POST'), hasLength(asked));
    expect(list().isUnsure(StopSubject.product, lagman.id), isFalse);
    expect(stopped(), isEmpty);
  });

  test('a lost answer: read at once', () async {
    await show();
    server.fault(
      '/owner/stop-list',
      method: 'POST',
      kind: FaultKind.lostAnswer,
    );
    await expectLater(
      list().stop(StopSubject.product, lagman.id),
      throwsA(isA<PartnerException>()),
    );
    await settled(server);
    expect(stopped(), <String>["Lag'mon"]);
    expect(list().isUnsure(StopSubject.product, lagman.id), isFalse);
  });

  test('a list asked for before a stop never takes it off', () async {
    await show();
    final Completer<void> gate = Completer<void>();
    server.fault(
      '/owner/stop-list',
      method: 'GET',
      kind: FaultKind.stale,
      gate: gate,
    );
    final Future<void> old = data.refresh();
    await settled(server);
    await list().stop(StopSubject.product, lagman.id);
    final List<int> shown = <int>[];
    list().changes.listen((_) => shown.add(list().entries.length));
    gate.complete();
    await old;
    await settled(server);
    expect(shown, isNotEmpty);
    expect(shown.toSet(), <int>{1});
  });

  test('a size switched off in the menu settings is switched on, its place '
      'kept', () async {
    final FakeVariant size = pizza.variants.last
      ..isActive = false
      ..hiddenReason = 'mavsumiy'
      ..sortOrder = 4;
    await show();
    final MenuDish dish = list().menu.last;
    expect(dish.variants.last.isActive, isFalse);
    expect(dish.variants.last.hiddenReason, 'mavsumiy');
    await list().showSize(dish, dish.variants.last);
    expect(list().menu.last.variants.last.isActive, isTrue);
    expect((size.isActive, size.sortOrder), (true, 4));
  });

  test('a time that has passed is refused and changes nothing', () async {
    await show();
    await expectLater(
      list().stop(
        StopSubject.product,
        lagman.id,
        until: server.now.subtract(const Duration(minutes: 1)),
      ),
      throwsA(
        isA<PartnerException>().having(
          (PartnerException e) => e.statusCode,
          'status',
          422,
        ),
      ),
    );
    expect(list().entries, isEmpty);
    expect(list().isUnsure(StopSubject.product, lagman.id), isFalse);
  });

  test('a timed stop leaves the list by itself when the server ended it', () {
    fakeAsync((FakeAsync time) {
      final FakePartnerServer server = FakePartnerServer();
      final FakeDish dish = server.addDish('Osh');
      final PartnerData data = server.data(timers: true);
      void pass(int seconds) {
        for (int i = 0; i < seconds; i++) {
          server.advance(const Duration(seconds: 1));
          time.elapse(const Duration(seconds: 1));
        }
      }

      unawaited(server.signIn(data));
      pass(1);
      data.stopList.show(12);
      pass(1);
      unawaited(
        data.stopList.stop(
          StopSubject.product,
          dish.id,
          until: server.now.add(const Duration(minutes: 5)),
        ),
      );
      // Only the end of the stop may read it
      server.fault(
        '/staff/alerts',
        kind: FaultKind.slow,
        gate: Completer<void>(),
      );
      pass(4 * 60);
      expect(data.stopList.entries, hasLength(1));
      pass(65);
      expect(data.stopList.entries, isEmpty);
      unawaited(data.dispose());
      time.elapse(const Duration(seconds: 1));
    });
  });

  test('nothing of it stays after the sign-out', () async {
    server.stop(StopSubject.product, lagman.id);
    await show();
    await data.session.signOut();
    expect(list().entries, isEmpty);
    expect(list().menu, isEmpty);
    expect(list().branchId, isNull);
  });
}
