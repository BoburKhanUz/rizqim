import 'dart:async';

import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;
import 'package:test/test.dart';

import 'support/wait.dart';

/// The two promises of H1-A2 that no screen can keep by itself: an account the app is not for never sounds an alarm,
/// and a sign-out always reaches the server, whose push would ring the phone of somebody who left.
void main() {
  late FakePartnerServer server;
  late MemoryKeyValueStore disk;

  setUp(() {
    server = FakePartnerServer();
    disk = MemoryKeyValueStore();
  });

  Future<void> settle() => settled(server);

  PartnerData phone() {
    final PartnerData data = server.data(store: disk);
    addTearDown(data.dispose);
    return data;
  }

  group('the first read of a session', () {
    late int loudest;

    void listen(PartnerData data) {
      loudest = 0;
      data.alarms.changes.listen((_) {
        final int n = data.alarms.open.length;
        if (n > loudest) loudest = n;
      });
    }

    setUp(() {
      server.addStaff(id: 40, name: 'Sardor', role: 'cashier', branchId: 12);
      server.addOrder();
    });

    test(
      'a cashier: refused, and no alarm was there even for a moment',
      () async {
        final PartnerData data = phone();
        listen(data);
        await server.signIn(data, staffId: 40);
        expect(data.session.stage, SessionStage.refused);
        expect(loudest, 0);
        expect(server.requestsTo('/staff/alerts'), isEmpty);
      },
    );

    test(
      'nor while the refusal does not come (no answer, 500, hanging)',
      () async {
        final PartnerData data = phone();
        listen(data);
        server.fault('/bootstrap', kind: FaultKind.status, times: -1);
        await server.signIn(data, staffId: 40);
        await data.refresh();
        expect(data.session.stage, SessionStage.starting);
        expect(data.session.problem!.failure, ApiFailure.server);
        expect(loudest, 0);
      },
    );

    test(
      'nor a manager who became a cashier while the app was closed',
      () async {
        await server.signIn(phone());
        server.staff[31]!.role = 'cashier';
        final PartnerData again = phone();
        listen(again);
        await again.start();
        await again.refresh();
        expect(again.session.stage, SessionStage.refused);
        expect(loudest, 0);
        // And once refused, a bootstrap that fails is no reason to ring either
        server.fault('/bootstrap', kind: FaultKind.status, times: -1);
        final PartnerData third = phone();
        listen(third);
        await third.start();
        await third.refresh();
        expect(loudest, 0);
      },
    );

    test(
      'whoever worked here before hears the alarm although the rest fails',
      () async {
        await server.signIn(phone());
        server.fault('/bootstrap', kind: FaultKind.status, times: -1);
        final PartnerData again = phone();
        await again.start();
        await again.refresh();
        expect(again.session.stage, SessionStage.starting);
        expect(again.alarms.sounding, hasLength(1));
      },
    );
  });

  group('a sign-out the server did not hear', () {
    FakeDevice device() => server.devices.values.single;

    test(
      'is told at the next start: no push goes to the phone any more',
      () async {
        final PartnerData data = phone();
        await server.signIn(data, pushToken: 'push-token-1');
        server.offline = true;
        await data.session.signOut();
        expect(data.session.stage, SessionStage.signedOut);
        expect(data.client.auth.user, isNull);
        expect(device().pushToken, 'push-token-1');

        // Hours later: the access token ran out meanwhile
        server
          ..offline = false
          ..advance(const Duration(hours: 5));
        final PartnerData again = phone();
        await again.start();
        await settle();
        expect(again.session.stage, SessionStage.signedOut);
        expect(device().pushToken, isNull);

        // Once
        final int asked = server.requests.length;
        final PartnerData third = phone();
        await third.start();
        await settle();
        expect(server.requests, hasLength(asked));
      },
    );

    test('is told when the app comes back to the screen', () async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server.offline = true;
      await data.session.signOut();
      server.offline = false;
      data.setForeground(true);
      await settle();
      expect(device().pushToken, isNull);
    });

    test(
      'is told when somebody else signs in, and does not touch them',
      () async {
        final PartnerData data = phone();
        await server.signIn(data, pushToken: 'push-token-1');
        server.offline = true;
        await data.session.signOut();
        server.offline = false;
        await server.signIn(data, staffId: 32, pushToken: 'push-token-1');
        await settle();
        String? tokenOf(int user) => server.devices.values
            .singleWhere((FakeDevice d) => d.userId == user)
            .pushToken;
        expect(tokenOf(31), isNull);
        expect(tokenOf(32), 'push-token-1');
        await data.refresh();
        expect(data.session.stage, SessionStage.ready);
        expect(data.session.bootstrap!.userId, 32);
      },
    );

    test('never ends the next session of the same person', () async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server.offline = true;
      await data.session.signOut();
      server.offline = false;
      // The logout cannot be told until the person is in again
      server.fault('/auth/logout', kind: FaultKind.status, times: 2);
      await server.signIn(data, pushToken: 'push-token-1');
      server.faults.clear();
      data.setForeground(true);
      await settle();
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(device().pushToken, 'push-token-1');
    });

    test(
      'under way when the person signs in again: the new session stays',
      () async {
        final PartnerData data = phone();
        await server.signIn(data, pushToken: 'push-token-1');
        final Completer<void> gate = Completer<void>();
        server.fault('/auth/logout', kind: FaultKind.slow, gate: gate);
        unawaited(data.session.signOut());
        await settle();
        final Future<void> again = server.signIn(
          data,
          pushToken: 'push-token-1',
        );
        await settle();
        gate.complete();
        await again;
        await settle();
        await data.refresh();
        expect(data.session.stage, SessionStage.ready);
        expect(device().pushToken, 'push-token-1');
      },
    );

    test('survives a phone switched off in the middle of it', () async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server.fault(
        '/auth/logout',
        kind: FaultKind.slow,
        gate: Completer<void>(),
      );
      unawaited(data.session.signOut());
      await settle();
      server.offline = true;
      final PartnerData again = phone();
      await again.start();
      await settle();
      expect(again.session.stage, SessionStage.signedOut);
      expect(again.client.auth.user, isNull);
      server.offline = false;
      final PartnerData third = phone();
      await third.start();
      await settle();
      expect(third.session.stage, SessionStage.signedOut);
      expect(device().pushToken, isNull);
    });

    test(
      'a session the server ended itself is not told about for ever',
      () async {
        final PartnerData data = phone();
        await server.signIn(data, pushToken: 'push-token-1');
        server.offline = true;
        await data.session.signOut();
        server
          ..offline = false
          ..revoke(31);
        data.setForeground(true);
        await settle();
        // The refresh it refused for good took the push token away
        expect(device().pushToken, isNull);
        final int asked = server.requests.length;
        data.setForeground(true);
        await settle();
        expect(server.requests, hasLength(asked));
      },
    );

    /// Signed out without a connection; the access token has run out since.
    Future<PartnerData> leftOffline() async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server.offline = true;
      await data.session.signOut();
      server
        ..offline = false
        ..advance(const Duration(hours: 5));
      return data;
    }

    for (final String path in <String>['/auth/logout', '/auth/refresh']) {
      for (final int status in <int>[400, 401, 403, 404, 422, 426]) {
        test('$path answers $status without a word on the session: told '
            'again, until the server has heard it', () async {
          final PartnerData data = await leftOffline();
          // Something in between (a proxy, a route that is being deployed)
          server.fault(path, kind: FaultKind.status, status: status, times: -1);
          data.setForeground(true);
          await settle();
          expect(server.requestsTo(path), isNotEmpty);
          expect(device().pushToken, 'push-token-1');
          server.faults.clear();
          data.setForeground(true);
          await settle();
          expect(device().pushToken, isNull);
        });
      }
    }

    test('a page of a Wi-Fi is no answer to a sign-out', () async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server.fault('/auth/', kind: FaultKind.html, status: 200, times: -1);
      await data.session.signOut();
      expect(data.session.stage, SessionStage.signedOut);
      data.setForeground(true);
      await settle();
      expect(device().pushToken, 'push-token-1');
      server.faults.clear();
      data.setForeground(true);
      await settle();
      expect(device().pushToken, isNull);
    });

    test("the phone's own clock decides nothing", () async {
      await leftOffline();
      // Two months ahead, and no answer of the server yet to correct it: every token looks long dead
      server.phoneAhead = const Duration(days: 60);
      await phone().start();
      await settle();
      expect(device().pushToken, isNull);
    });

    test('the answer of its refresh is lost, and the phone is out of reach '
        'for a day: still told', () async {
      final PartnerData data = await leftOffline();
      server.fault('/auth/refresh', kind: FaultKind.lostAnswer);
      data.setForeground(true);
      await settle();
      expect(device().pushToken, 'push-token-1');
      server.advance(const Duration(days: 1));
      await phone().start();
      await settle();
      expect(device().pushToken, isNull);
    });

    test('two that overlap: each is told for itself', () {
      fakeAsync((FakeAsync async) {
        void soon() => async.elapse(const Duration(milliseconds: 1));
        FakeDevice of(int staffId) => server.devices.values.singleWhere(
          (FakeDevice d) => d.userId == staffId,
        );
        final PartnerData data = server.data(store: disk);
        server.signIn(data, pushToken: 'push-token-1');
        soon();
        // Ali's request hangs and will fail
        final Completer<void> gate = Completer<void>();
        server
          ..fault('/auth/logout', gate: gate)
          ..fault('/auth/logout', times: -1);
        data.session.signOut();
        soon();
        server.signIn(data, staffId: 32, pushToken: 'push-token-1');
        async.elapse(const Duration(seconds: 13));
        expect(data.session.bootstrap!.userId, 32);

        server.faults.clear();
        data.session.signOut();
        soon();
        expect(data.client.auth.user, isNull);
        expect(of(32).pushToken, isNull);
        gate.complete();
        soon();
        // Nodira's answer was not Ali's
        expect(of(31).pushToken, 'push-token-1');
        data.setForeground(true);
        soon();
        expect(of(31).pushToken, isNull);
        data.dispose();
        soon();
      });
    });

    test('the same person twice: the first one ending late does not take the '
        'second for told', () {
      fakeAsync((FakeAsync async) {
        void soon() => async.elapse(const Duration(milliseconds: 1));
        final PartnerData data = server.data(store: disk);
        server.signIn(data, pushToken: 'push-token-1');
        soon();
        final Completer<void> gate = Completer<void>();
        server.fault('/auth/logout', kind: FaultKind.stale, gate: gate);
        data.session.signOut();
        soon();
        server.signIn(data, pushToken: 'push-token-1');
        async.elapse(const Duration(seconds: 13));
        expect(data.session.stage, SessionStage.ready);
        server.fault('/auth/logout');
        data.session.signOut();
        soon();
        gate.complete();
        soon();
        expect(device().pushToken, 'push-token-1');
        data.setForeground(true);
        soon();
        expect(device().pushToken, isNull);
        data.dispose();
        soon();
      });
    });
  });

  group('the answer of a refresh is lost', () {
    FakeDevice device() => server.devices.values.single;

    /// Signed in, then the access token ran out and the answer of the refresh got lost.
    Future<PartnerData> lost() async {
      final PartnerData data = phone();
      await server.signIn(data, pushToken: 'push-token-1');
      server
        ..expireAccess()
        ..fault('/auth/refresh', kind: FaultKind.lostAnswer)
        ..fault('/auth/refresh', times: -1);
      await data.refresh();
      expect(data.session.problem!.failure, ApiFailure.network);
      server.faults.clear();
      return data;
    }

    test('the session goes on for days, not for seconds', () async {
      final PartnerData data = await lost();
      server.advance(const Duration(days: 2, hours: 23));
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.problem, isNull);
      expect(device().pushToken, 'push-token-1');
    });

    test('ten times', () async {
      final PartnerData data = await lost();
      server.fault('/auth/refresh', kind: FaultKind.lostAnswer, times: 9);
      while (server.faults.isNotEmpty) {
        await data.refresh();
      }
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.problem, isNull);
    });

    test('and not once more: a copy. Signed out, and the phone gets no push '
        'any more', () async {
      final PartnerData data = await lost();
      server.fault('/auth/refresh', kind: FaultKind.lostAnswer, times: 10);
      while (server.faults.isNotEmpty) {
        await data.refresh();
      }
      await data.refresh();
      await settle();
      expect(data.session.stage, SessionStage.signedOut);
      expect(data.session.ended, SessionEnd.expired);
      expect(device().pushToken, isNull);
    });

    test('found only after the three days: the same', () async {
      final PartnerData data = await lost();
      server.passRefreshRepeat(31);
      await data.refresh();
      await settle();
      expect(data.session.stage, SessionStage.signedOut);
      expect(device().pushToken, isNull);
    });
  });
}
