import 'dart:async';

import 'package:courier_data/courier_data.dart' hide NamedRef;
import 'package:courier_data/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';

import 'support/harness.dart';

/// What of a customer is in the fixtures' delivery (`courier.delivery.accepted`).
final RegExp _customer = RegExp(r'dropoff":\{|customer":\{');

Future<PhoneWorld> _started({bool onboarded = true}) async {
  final PhoneWorld w = PhoneWorld(onboarded: onboarded);
  addTearDown(w.kill);
  await w.services.auth.restore();
  await w.session.start();
  return w;
}

Future<void> _restart(PhoneWorld w) async {
  await w.kill();
  w.boot();
  await w.services.auth.restore();
  await w.session.start();
  await w.idle();
}

void main() {
  test('nobody signed in: the sign-in screen, and nothing is asked', () async {
    final PhoneWorld w = await _started();
    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.session.endReason, isNull);
    expect(w.server.requests, isEmpty);
  });

  test(
    'a signed-in courier comes back after a restart, without a connection too',
    () async {
      final PhoneWorld w = await _started();
      w.server.addDelivery();
      await w.signIn();
      expect(w.session.phase, SessionPhase.active);
      expect(w.store.deliveries, hasLength(1));

      w.server.offline = true;
      await _restart(w);
      expect(w.session.phase, SessionPhase.active);
      expect(w.store.deliveries, hasLength(1));
    },
  );

  test('killed between the token and the first answer: asked again at the next start', () async {
    final PhoneWorld w = await _started();
    w.server.offline = true;
    await w.signIn();
    expect(w.session.phase, SessionPhase.blocked);
    expect(w.session.problem!.failure, ApiFailure.network);

    await _restart(w);
    expect(w.session.phase, SessionPhase.blocked);

    w.server.offline = false;
    await w.session.retry();
    expect(w.session.phase, SessionPhase.active);
  });

  test('a forced sign-out removes the customers and keeps the journal; the actions go out when the courier is back', () async {
    final PhoneWorld w = await _started();
    w.openShift();
    final String uuid = w.server.addDelivery().uuid;
    await w.signIn();
    expect((await w.documents()).values.join(), matches(_customer));

    w.server.offline = true;
    await w.store.pickedUp(uuid);
    await w.idle();
    w.server
      ..offline = false
      ..killRefresh();
    await w.store.refresh();
    await w.idle();

    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.session.endReason, isNotNull);
    expect(w.services.auth.user, isNull);
    expect(w.store.deliveries, isEmpty);
    expect((await w.documents()).values.join(), isNot(matches(_customer)));
    expect(w.disk.lines.join(), contains(uuid), reason: 'the journal stays');
    expect(w.server.applied, isEmpty);

    await w.signIn();
    expect(w.server.appliedBy(sardor).map((FakeAppliedOp o) => o.type), [
      'picked_up',
    ]);
  });

  test('the token died before the store heard of it: the customers go all the same', () async {
    final PhoneWorld w = await _started();
    w.server.addDelivery();
    await w.signIn();
    // another request of the app (the push token) meets the dead session first
    w.server.killRefresh();
    await expectLater(w.services.auth.refresh(), throwsA(anything));
    await w.idle();
    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.session.endReason, 'refresh_reused');
    expect(w.store.owner, isNull);
    expect((await w.documents()).values.join(), isNot(matches(_customer)));
  });

  test('signing out by hand is refused while a delivery is in hand', () async {
    final PhoneWorld w = await _started();
    w.openShift();
    w.server.addDelivery(state: 'picked_up');
    await w.signIn();

    // confirming does not help: the food is with the courier
    expect(await w.session.signOut(confirmed: true), SignOutAnswer.refused);
    expect(w.session.phase, SessionPhase.active);
    expect(w.services.auth.user, isNotNull);
    expect(w.count('/auth/logout'), 0);
  });

  test('blocked by RIZQIM, with actions that wait: no sign-out, for there is '
      'no way back in to send them', () async {
    final PhoneWorld w = await _started();
    w.addRizqim();
    final FakeDelivery d = w.server.addDelivery(
      courierId: rizqim,
      state: 'at_customer',
      storeName: 'Rizqim Burger',
      confirmation: 'none',
    );
    await w.signIn(rizqim);
    w.server.offline = true;
    await w.store.delivered(d.uuid, cashCollected: false);
    await w.idle();
    w.server.block(rizqim);
    // The block is heard, the action is not taken yet
    w.server
      ..offline = false
      ..lockDelivery(d.uuid, times: 9);
    await w.store.refresh();
    expect(w.store.me!.courier.isBlocked, isTrue);
    expect(w.store.pendingActions, hasLength(1));

    expect(await w.session.signOut(), SignOutAnswer.refused);
    expect(await w.session.signOut(confirmed: true), SignOutAnswer.refused);
    expect(w.session.phase, SessionPhase.active);
    expect(w.session.accountBlocked, isFalse);
  });

  for (final String waits in <String>['picked_up', 'delivered']) {
    test(
      'blocked, "$waits" waits and RIZQIM\'s couriers are switched off: '
      'nobody will take it, so the usual second word lets them out',
      () async {
        final PhoneWorld w = await _started();
        w.addRizqim();
        final FakeDelivery d = w.server.addDelivery(
          courierId: rizqim,
          state: waits == 'picked_up' ? 'accepted' : 'at_customer',
          storeName: 'Rizqim Burger',
          confirmation: 'none',
        );
        await w.signIn(rizqim);
        w.server.offline = true;
        await (waits == 'picked_up'
            ? w.store.pickedUp(d.uuid)
            : w.store.delivered(d.uuid, cashCollected: false));
        await w.idle();
        w.server.block(rizqim);
        w.server
          ..offline = false
          ..lockDelivery(d.uuid, times: 9);
        await w.store.refresh();
        expect(await w.session.signOut(confirmed: true), SignOutAnswer.refused);

        w.server.fleetOn = false;
        await w.store.refresh();
        await w.store.syncNow();
        await w.idle();
        expect(w.session.phase, SessionPhase.active);
        expect(w.store.pendingActions, hasLength(1));
        expect(await w.session.signOut(), SignOutAnswer.needsConfirmation);
        expect(await w.session.signOut(confirmed: true), SignOutAnswer.done);
        expect(w.session.phase, SessionPhase.signedOut);
      },
    );
  }

  test(
    'signing out with waiting actions needs a second word, and keeps them',
    () async {
      final PhoneWorld w = await _started();
      w.openShift();
      final String uuid = w.server.addDelivery(state: 'at_customer').uuid;
      await w.signIn();
      w.server.offline = true;
      await w.store.delivered(uuid, cashCollected: true);
      await w.idle();

      expect(await w.session.signOut(), SignOutAnswer.needsConfirmation);
      expect(w.session.phase, SessionPhase.active);

      expect(await w.session.signOut(confirmed: true), SignOutAnswer.done);
      expect(w.session.phase, SessionPhase.signedOut);
      expect(w.session.endReason, isNull, reason: 'nobody was thrown out');
      expect(w.services.auth.user, isNull);
      expect((await w.documents()).values.join(), isNot(matches(_customer)));

      w.server.offline = false;
      await w.signIn();
      expect(w.server.appliedBy(sardor).single.type, 'delivered');
    },
  );

  test('another courier on the same phone neither sees nor sends the first one\'s journal', () async {
    final PhoneWorld w = await _started();
    w.openShift();
    final String uuid = w.server.addDelivery().uuid;
    await w.signIn();
    w.server.offline = true;
    await w.store.pickedUp(uuid);
    await w.idle();
    w.server
      ..offline = false
      ..killRefresh();
    await w.store.refresh();
    await w.idle();

    final int before = w.count('/courier/sync');
    await w.signIn(botir);
    expect(w.session.phase, SessionPhase.active);
    expect(w.store.owner!.courierId, botir);
    expect(w.store.pendingActions, isEmpty);
    expect(w.store.deliveries, isEmpty);
    expect(w.count('/courier/sync'), before);
    expect(w.server.applied, isEmpty);

    expect(await w.session.signOut(), SignOutAnswer.done);
    await w.signIn();
    expect(w.server.appliedBy(sardor).single.deliveryUuid, uuid);
    expect(w.server.appliedBy(botir), isEmpty);
  });

  test(
    'not a courier: told so, let in once the store has given the right',
    () async {
      final PhoneWorld w = await _started();
      w.server.couriers[sardor]!.isCourier = false;
      await w.signIn();
      expect(w.session.phase, SessionPhase.blocked);
      expect(w.session.problem!.reason, RefusalReason.notCourier);

      w.server.couriers[sardor]!.isCourier = true;
      await w.session.retry();
      expect(w.session.phase, SessionPhase.active);
    },
  );

  test('a blocked sign-in can be left for another number', () async {
    final PhoneWorld w = await _started();
    w.server.couriers[sardor]!.appOn = false;
    await w.signIn();
    expect(w.session.problem!.reason, RefusalReason.courierAppOff);
    expect(await w.session.signOut(), SignOutAnswer.done);
    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.services.auth.user, isNull);
  });

  test('an outdated app with nothing in hand is stopped, with the way to the new one', () async {
    final PhoneWorld w = await _started();
    w.server.couriers[sardor]!.outdated = true;
    await w.signIn();
    expect(w.session.phase, SessionPhase.blocked);
    expect(w.session.update!.url, startsWith('https://'));
    expect(w.session.updateBlocks, isTrue);

    w.server.couriers[sardor]!.outdated = false;
    await w.session.retry();
    expect(w.session.phase, SessionPhase.active);
    expect(w.session.update, isNull);
    expect(w.session.updateBlocks, isFalse);
  });

  test('outdated in the middle of a shift: the work goes on, the queue is sent, then the gate closes', () async {
    final PhoneWorld w = await _started();
    w.openShift();
    final String uuid = w.server.addDelivery(state: 'at_customer').uuid;
    await w.signIn();
    expect(w.session.updateBlocks, isFalse);

    w.server.couriers[sardor]!.outdated = true;
    w.server.offline = true;
    await w.store.delivered(uuid, cashCollected: true);
    w.server.offline = false;
    await w.store.refresh(unconditional: true);
    await w.idle();
    expect(w.session.update, isNotNull);
    expect(w.session.updateBlocks, isFalse, reason: 'the shift is open');
    expect(w.server.applied.single.type, 'delivered');

    await w.store.endShift();
    await w.idle();
    expect(w.session.updateBlocks, isTrue);
  });

  test('an answer that does not name the version blocks nothing', () async {
    final PhoneWorld w = await _started();
    await w.signIn();
    w.server.fault('/courier/', status: 500, kind: FaultKind.status, times: 4);
    await w.store.refresh(unconditional: true);
    expect(w.session.update, isNull);
    expect(w.session.updateBlocks, isFalse);
    expect(w.session.phase, SessionPhase.active);
  });

  test('the device keeps its id over a sign-out', () async {
    final PhoneWorld w = await _started();
    expect((await w.session.device.forSignIn()).uuid, isNull);
    await w.signIn(sardor, '7b6d1f1e-52a4-4d0e-9f0b-00000000abcd');
    await w.session.signOut();
    expect(
      (await w.session.device.forSignIn()).uuid,
      '7b6d1f1e-52a4-4d0e-9f0b-00000000abcd',
    );
    await _restart(w);
    expect(
      (await w.session.device.forSignIn()).uuid,
      '7b6d1f1e-52a4-4d0e-9f0b-00000000abcd',
    );
  });

  test('killed in the middle of a sign-out: the next start finishes it', () async {
    final PhoneWorld w = await _started();
    w.server.addDelivery();
    await w.signIn();
    // the server does not answer the sign-out, the app is killed while it waits
    final Completer<void> gate = Completer<void>();
    w.server.fault('/auth/logout', kind: FaultKind.slow, gate: gate);
    final Future<SignOutAnswer> leaving = w.session.signOut();
    while (w.count('/auth/logout') == 0) {
      await Future<void>.delayed(Duration.zero);
    }
    final Map<String, String> secure = Map<String, String>.of(w.secure.values);
    gate.complete();
    await leaving;
    w.secure.values
      ..clear()
      ..addAll(secure);

    await _restart(w);
    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.services.auth.user, isNull);
  });

  test('signing out works without a connection', () async {
    final PhoneWorld w = await _started();
    await w.signIn();
    w.server.offline = true;
    expect(await w.session.signOut(), SignOutAnswer.done);
    expect(w.session.phase, SessionPhase.signedOut);
    expect(w.services.auth.user, isNull);
  });

  test('a journal that cannot be opened stops the app instead of working without one', () async {
    final PhoneWorld w = PhoneWorld();
    addTearDown(w.kill);
    w.diskError = StateError('disk');
    await w.giveToken();
    await w.session.start();
    expect(w.session.phase, SessionPhase.storageFailed);
    expect(w.session.canSignInAnew, isFalse);
    expect(w.errors, hasLength(1));

    w.diskError = null;
    await w.session.retry();
    expect(w.session.phase, SessionPhase.active);
  });

  test(
    'secure storage that cannot be read is said, not taken for "signed out"',
    () async {
      final PhoneWorld w = PhoneWorld();
      addTearDown(w.kill);
      await w.giveToken();
      await w.session.start();
      await w.idle();
      await w.kill();

      w.secure.failing = true;
      w.boot();
      await w.services.auth.restore();
      await w.session.start();
      expect(w.session.phase, SessionPhase.storageFailed);
      expect(w.session.canSignInAnew, isTrue);

      w.secure.failing = false;
      await w.session.retry();
      await w.idle();
      expect(w.session.phase, SessionPhase.active);
    },
  );
}
