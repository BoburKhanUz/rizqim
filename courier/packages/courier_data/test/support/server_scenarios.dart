import 'package:courier_data/courier_data.dart';
import 'package:rizqim_api/rizqim_api.dart' show ApiException, RizqimClient;
import 'package:test/test.dart';

import 'server_check.dart';
import 'world.dart' show failure, refusal;

const Duration _wait = Duration(seconds: 601);
const Duration _returnWait = Duration(seconds: 1201);

/// A courier's days, each on a store of its own. What is expected here is the contract (docs/PHASE7_PLAN.md 5 and 7.2):
/// it holds on [FakeCheckServer] (`test/server_scenarios_test.dart`) and on Laravel (`test_server/`), and there the
/// answers of the two are compared as well.
final Map<String, Future<void> Function(CheckRun)>
serverScenarios = <String, Future<void> Function(CheckRun)>{
  'a day: offer, accept, pick up, arrive, deliver, end the shift':
      (CheckRun run) async {
        final int store = await run.server.store();
        final CheckCourier sardor = await run.server.courier(store, 'Sardor');
        final CheckPhone phone = await run.phone();
        final CourierStore app = await phone.signIn(sardor);
        expect(app.me!.courier.id, sardor.id);
        expect(app.me!.courier.store.id, store);
        expect(app.onShift, isFalse);
        expect(app.deliveries, isEmpty);

        await app.startShift(notificationsEnabled: true);
        await phone.idle();
        expect(app.onShift, isTrue);
        expect(app.shift!.thisDevice, isTrue);

        final String d = await run.server.give(sardor);
        await phone.refresh();
        expect(app.offers.single.uuid, d);
        expect(app.offers.single.customer, isNull);
        expect(app.offers.single.dropoff, isNotNull);
        await app.accept(d);
        await phone.idle();
        expect(app.delivery(d)!.state, DeliveryState.accepted);
        expect(app.delivery(d)!.customer, isNotNull);

        // Nothing new: the list is not sent again
        final int before = phone.line.answers.length;
        await phone.refresh();
        await phone.refresh();
        expect(
          phone.line.answers
              .skip(before)
              .where((({String path, int status}) a) => a.status == 304),
          isNotEmpty,
        );

        await run.applied(phone, app.pickedUp(d));
        expect(app.delivery(d)!.state, DeliveryState.pickedUp);
        await expectLater(
          app.endShift(),
          refusal(RefusalReason.activeDeliveries),
        );
        await run.applied(
          phone,
          app.arrived(d, at: const CourierPoint(41.3111, 69.2406, acc: 12)),
        );
        expect(app.delivery(d)!.state, DeliveryState.atCustomer);
        await run.applied(phone, app.delivered(d, cashCollected: true));
        expect(app.delivery(d), isNull);
        expect(app.issues, isEmpty);
        await app.loadHistory();
        expect(app.history.single.uuid, d);
        expect(app.history.single.state, DeliveryState.delivered);
        expect(app.history.single.customer, isNull);

        final Shift ended = await app.endShift();
        expect(ended.isOpen, isFalse);
        expect(ended.endReason, ShiftEndReason.manual);
        await phone.idle();
        expect(app.onShift, isFalse);
      },
  'the customer\'s code: none, wrong, right': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith(const <String, Object?>{
      'confirmation': 'code',
    });
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.atCustomer(phone, sardor);
    expect(app.delivery(d)!.codeAttemptsLeft, 5);

    await run.rejected(
      phone,
      app.delivered(d, cashCollected: true),
      SyncRejectReason.confirmationRequired,
    );
    // The cash comes first: no attempt is spent
    await run.rejected(
      phone,
      app.delivered(d, cashCollected: false, code: 'nope'),
      SyncRejectReason.cashRequired,
    );
    final ActionOutcome wrong = await run.rejected(
      phone,
      app.delivered(d, cashCollected: true, code: 'nope'),
      SyncRejectReason.codeInvalid,
    );
    expect(wrong.data!['attempts_left'], 4);
    expect(app.delivery(d)!.codeAttemptsLeft, 4);
    expect(app.delivery(d)!.state, DeliveryState.atCustomer);
    await run.applied(
      phone,
      app.delivered(d, cashCollected: true, code: await run.server.code(d)),
    );
    expect(app.delivery(d), isNull);
  },
  'a cash order that was paid at the store: nothing is taken at the door':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.server.give(sardor, paid: true);
        await phone.refresh();
        await app.accept(d);
        await run.applied(phone, app.pickedUp(d));
        await run.applied(phone, app.arrived(d));
        expect(app.delivery(d)!.payment.isCash, isTrue);
        expect(app.delivery(d)!.payment.paid, isTrue);
        expect(app.delivery(d)!.payment.collectsCash, isFalse);
        await run.applied(phone, app.delivered(d, cashCollected: false));
        expect(app.delivery(d), isNull);
      },
  'the code is locked after five wrong ones': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith(const <String, Object?>{
      'confirmation': 'code',
    });
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.atCustomer(phone, sardor, cash: false);
    for (var left = 4; left > 0; left--) {
      final ActionOutcome o = await run.rejected(
        phone,
        app.delivered(d, cashCollected: false, code: 'nope'),
        SyncRejectReason.codeInvalid,
      );
      expect(o.data!['attempts_left'], left);
    }
    await run.rejected(
      phone,
      app.delivered(d, cashCollected: false, code: 'nope'),
      SyncRejectReason.codeLocked,
    );
    expect(app.delivery(d)!.codeAttemptsLeft, 0);
    await run.rejected(
      phone,
      app.delivered(d, cashCollected: false, code: await run.server.code(d)),
      SyncRejectReason.codeLocked,
    );
    // Offline nothing stops the courier: the staff see it
    phone.line.cut = true;
    expect(await phone.word(app.delivered(d, cashCollected: false)), isNull);
    phone.line.cut = false;
    await phone.refresh();
    expect(app.pendingActions, isEmpty);
    await app.loadHistory();
    expect(app.history.single.flags.disputed, isTrue);
  },
  'a refused code whose answer was lost is decided anew as an offline one':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'confirmation': 'code'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.atCustomer(phone, sardor);
        phone.line.loses = '/courier/sync';
        expect(
          await phone.word(app.delivered(d, cashCollected: true, code: 'nope')),
          isNull,
        );
        expect(app.pendingActions.single.offline, isTrue);
        await phone.refresh();
        await app.syncNow();
        await phone.idle();
        expect(app.pendingActions, isEmpty);
        expect(app.issues, isEmpty);
        await app.loadHistory();
        expect(app.history.single.uuid, d);
        expect(app.history.single.flags.disputed, isTrue);
      },
  'failed and brought back, with the waits': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.offered(phone, sardor);
    await app.accept(d);
    await run.applied(phone, app.pickedUp(d));
    await run.rejected(
      phone,
      app.failed(d, reason: 'absent'),
      SyncRejectReason.invalidState,
    );
    await run.applied(phone, app.arrived(d));
    final ActionOutcome early = await run.rejected(
      phone,
      app.failed(d, reason: 'absent', callAttempts: 2),
      SyncRejectReason.waitRequired,
    );
    expect(early.data!['wait_s'], inInclusiveRange(540, 600));
    await run.server.pass(d, _wait);
    await run.applied(
      phone,
      app.failed(d, reason: 'absent', note: 'Eshik yopiq', callAttempts: 2),
    );
    final Delivery failed = app.delivery(d)!;
    expect(failed.state, DeliveryState.failed);
    expect(failed.fail!.canReturnAt, isNotNull);
    await run.rejected(
      phone,
      app.delivered(d, cashCollected: false),
      SyncRejectReason.cashRequired,
    );
    await run.rejected(phone, app.returned(d), SyncRejectReason.waitRequired);
    await run.server.pass(d, _returnWait);
    await run.applied(phone, app.returned(d));
    await phone.refresh();
    expect(app.delivery(d)!.times.returnedAt, isNotNull);
    expect((await phone.word(app.returned(d)))!.status, SyncStatus.duplicate);
  },
  'a wrong address needs no wait, at the door or before it':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String door = await run.atCustomer(phone, sardor);
        await run.applied(phone, app.failed(door, reason: 'wrong_address'));
        expect(app.delivery(door)!.state, DeliveryState.failed);
        final String way = await run.offered(phone, sardor);
        await app.accept(way);
        await run.applied(phone, app.pickedUp(way));
        await run.applied(phone, app.failed(way, reason: 'wrong_address'));
        expect(app.delivery(way)!.state, DeliveryState.failed);
      },
  'decline, an offer that ran out, an offer that was never theirs':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckCourier botir = await run.server.courier(
          sardor.store,
          'Botir',
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.offered(phone, sardor);
        await app.decline(d, reason: 'too_far');
        await phone.idle();
        expect(app.deliveries, isEmpty);
        await expectLater(app.accept(d), refusal(RefusalReason.notAssigned));

        final String late = await run.offered(phone, sardor);
        await run.server.pass(late, const Duration(seconds: 200));
        await expectLater(
          app.accept(late),
          refusal(RefusalReason.offerExpired),
        );

        final String his = await run.server.give(botir);
        await expectLater(app.accept(his), refusal(RefusalReason.notFound));
        await expectLater(
          app.decline(his, reason: 'too_far'),
          refusal(RefusalReason.notFound),
        );
        expect(await app.fetchDelivery(his), isNull);

        final String taken = await run.offered(phone, sardor);
        await app.accept(taken);
        await run.applied(phone, app.pickedUp(taken));
        await expectLater(
          app.decline(taken, reason: 'too_far'),
          refusal(RefusalReason.alreadyPickedUp),
        );
      },
  'a store without decline': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith(const <String, Object?>{
      'decline_enabled': false,
    });
    final CheckPhone phone = await run.onShift(sardor);
    expect(phone.store.settings!.declineEnabled, isFalse);
    final String d = await run.offered(phone, sardor);
    await expectLater(
      phone.store.decline(d, reason: 'too_far'),
      refusal(RefusalReason.declineDisabled),
    );
    expect(phone.store.delivery(d), isNotNull);
  },
  'the kitchen has not finished': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith(const <String, Object?>{
      'pickup_requires_ready': true,
    });
    final CheckPhone phone = await run.onShift(sardor);
    final String d = await run.server.give(sardor, ready: false);
    await phone.refresh();
    await phone.store.accept(d);
    await run.rejected(
      phone,
      phone.store.pickedUp(d),
      SyncRejectReason.notReady,
    );
    expect(phone.store.delivery(d)!.state, DeliveryState.accepted);
  },
  'the access token runs out: by the phone\'s clock and by the server\'s':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        // Seconds before its end by the phone's clock: renewed before the request
        phone.ahead = const Duration(minutes: 14, seconds: 45);
        await phone.refresh();
        expect(phone.store.session, CourierSession.active);
        expect(phone.client.auth.refreshCalls, isPositive);
        phone.ahead = Duration.zero;
        final int before = phone.client.auth.refreshCalls;
        await run.server.expireAccess(sardor);
        await phone.refresh();
        expect(phone.store.session, CourierSession.active);
        expect(phone.store.refreshError, isNull);
        expect(phone.client.auth.refreshCalls, before + 1);
        final String d = await run.offered(phone, sardor);
        await run.server.expireAccess(sardor);
        await phone.store.accept(d);
        expect(phone.store.delivery(d)!.state, DeliveryState.accepted);
      },
  'the answer to a refresh is lost': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    await run.server.expireAccess(sardor);
    phone.line.loses = '/auth/refresh';
    await phone.refresh();
    expect(phone.store.session, CourierSession.active);
    expect(phone.store.refreshError!.failure, ApiFailure.network);
    await phone.refresh();
    expect(phone.store.session, CourierSession.active);
    expect(phone.store.refreshError, isNull);
  },
  'the answer to a refresh is lost and the phone is hours without a network':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final String d = await run.offered(phone, sardor);
        await phone.store.accept(d);
        await phone.idle();
        await run.server.expireAccess(sardor);
        phone.line.loses = '/auth/refresh';
        await phone.refresh();
        phone.line.cut = true;
        await phone.store.pickedUp(d);
        await phone.idle();
        phone.line.cut = false;
        await run.server.passSinceRefresh(sardor, const Duration(hours: 5));
        // No sign-in in the middle of a day's work: the same token asks again, and what waited goes out
        await phone.refresh();
        expect(phone.store.session, CourierSession.active);
        await phone.store.syncNow();
        await phone.idle();
        expect(phone.store.pendingActions, isEmpty);
        expect(phone.store.delivery(d)!.state, DeliveryState.pickedUp);
      },
  'an old refresh token ends the session, the queue stays':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final String d = await run.offered(phone, sardor);
        await phone.store.accept(d);
        await run.server.expireAccess(sardor);
        phone.line.loses = '/auth/refresh';
        await phone.refresh();
        phone.line.cut = true;
        await phone.store.pickedUp(d);
        await phone.idle();
        phone.line.cut = false;
        await run.server.passSinceRefresh(sardor, const Duration(days: 4));
        await phone.refresh();
        expect(phone.store.session, CourierSession.expired);
        expect(phone.client.auth.user, isNull);
        expect(phone.store.othersWaiting, 1);
        await phone.signIn(sardor);
        expect(phone.store.pendingActions, isEmpty);
        expect(phone.store.delivery(d)!.state, DeliveryState.pickedUp);
      },
  'a delivery without a connection goes out in one batch':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String a = await run.offered(phone, sardor);
        await app.accept(a);
        final String b = await run.offered(phone, sardor);
        await app.accept(b);
        await phone.idle();
        phone.line.cut = true;
        await app.pickedUp(a);
        await app.pickedUp(b);
        phone.ahead += const Duration(minutes: 5);
        await app.arrived(a);
        await app.delivered(a, cashCollected: true);
        phone.ahead += const Duration(minutes: 5);
        await app.arrived(b);
        phone.ahead += _wait;
        await app.failed(b, reason: 'absent');
        phone.ahead += _returnWait;
        await app.returned(b);
        await phone.idle();
        expect(app.pendingActions, hasLength(7));
        expect(app.online, isFalse);
        // The app is killed on the way: nothing is lost
        await phone.restart();
        expect(app.pendingActions.length, phone.store.pendingActions.length);
        phone.line.cut = false;
        // The first batch arrives, its answer does not: the same ops go again
        phone.line.loses = '/courier/sync';
        await phone.refresh();
        await phone.store.syncNow();
        await phone.refresh();
        expect(phone.store.pendingActions, isEmpty);
        expect(phone.store.issues, isEmpty);
        expect(phone.store.delivery(a), isNull);
        expect(phone.store.delivery(b)!.times.returnedAt, isNotNull);
        final Delivery back = phone.store.delivery(b)!;
        expect(back.times.assignedAt!.isAfter(back.times.pickedUpAt!), isFalse);
      },
  'given to another courier while offline, before the pick-up':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckCourier botir = await run.server.courier(
          sardor.store,
          'Botir',
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CheckPhone other = await run.onShift(botir);
        final String d = await run.offered(phone, sardor);
        await phone.store.accept(d);
        await phone.idle();
        phone.line.cut = true;
        await phone.store.pickedUp(d);
        await phone.idle();
        await run.server.reassign(d, botir);
        phone.line.cut = false;
        await phone.refresh();
        expect(phone.store.pendingActions, isEmpty);
        expect(
          phone.store.issues.single.outcome!.reason,
          SyncRejectReason.notAssigned,
        );
        await phone.refresh();
        expect(phone.store.delivery(d), isNull);
        await other.refresh();
        expect(other.store.offers.single.uuid, d);
        await other.store.accept(d);
        await run.applied(other, other.store.pickedUp(d));
      },
  'given to another courier on the way: the food changes hands':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckCourier botir = await run.server.courier(
          sardor.store,
          'Botir',
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CheckPhone other = await run.onShift(botir);
        final String d = await run.atCustomer(phone, sardor);
        await run.server.reassign(d, botir);
        await phone.refresh();
        final Delivery former = phone.store.delivery(d)!;
        expect(former.handover!.role, HandoverRole.to);
        expect(former.customer, isNull);
        expect(former.dropoff, isNull);
        await run.rejected(
          phone,
          phone.store.delivered(d, cashCollected: true),
          SyncRejectReason.notAssigned,
        );
        await other.refresh();
        final Delivery his = other.store.delivery(d)!;
        expect(his.state, DeliveryState.pickedUp);
        expect(his.handover!.role, HandoverRole.from);
        await run.applied(other, other.store.pickedUp(d));
        await other.refresh();
        expect(other.store.delivery(d)!.handover, isNull);
        await phone.refresh();
        expect(phone.store.delivery(d), isNull);
        await run.applied(other, other.store.arrived(d));
      },
  'the next courier forgets to confirm the hand-over': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckCourier botir = await run.server.courier(sardor.store, 'Botir');
    final CheckPhone phone = await run.onShift(sardor);
    final CheckPhone other = await run.onShift(botir);
    final String d = await run.atCustomer(phone, sardor);
    await run.server.reassign(d, botir);
    await other.refresh();
    await run.applied(other, other.store.arrived(d));
    await other.refresh();
    expect(other.store.delivery(d)!.flags.handoverPending, isFalse);
    expect(other.store.delivery(d)!.handover, isNull);
    await phone.refresh();
    expect(phone.store.delivery(d), isNull);
  },
  'cancelled on the way while offline: the food comes back':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.offered(phone, sardor);
        await app.accept(d);
        await run.applied(phone, app.pickedUp(d));
        phone.line.cut = true;
        await app.arrived(d);
        await phone.idle();
        await run.server.cancel(d);
        phone.line.cut = false;
        await phone.refresh();
        expect(
          app.issues.single.outcome!.reason,
          SyncRejectReason.orderCanceled,
        );
        expect(app.delivery(d)!.mustReturnFood, isTrue);
        expect(app.delivery(d)!.customer, isNull);
        await run.applied(phone, app.returned(d));
        expect(
          (await phone.ops(<Json>[phone.op(90, 'returned', d)]))
              .single['status'],
          'duplicate',
        );
        await phone.refresh();
        expect(app.delivery(d), isNull);
      },
  'cancelled before the pick-up the phone reports': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.offered(phone, sardor);
    await app.accept(d);
    await phone.idle();
    phone.line.cut = true;
    await app.pickedUp(d);
    await phone.idle();
    await run.server.cancel(d);
    phone.line.cut = false;
    await phone.refresh();
    expect(app.issues.single.outcome!.reason, SyncRejectReason.orderCanceled);
    await phone.refresh();
    // The courier says they have the food: it is brought back
    expect(app.delivery(d)!.mustReturnFood, isTrue);
    await run.applied(phone, app.returned(d));
  },
  'the shift is taken over by a second phone': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone first = await run.onShift(sardor);
    final String d = await run.offered(first, sardor);
    await first.store.accept(d);
    await first.idle();
    final CheckPhone second = await run.phone();
    await second.signIn(sardor);
    expect(second.store.shiftOnOtherDevice, isTrue);
    await expectLater(
      second.store.startShift(notificationsEnabled: true),
      throwsA(
        isA<CourierApiException>().having(
          (CourierApiException e) => e.canTakeOver,
          'canTakeOver',
          isTrue,
        ),
      ),
    );
    await second.store.startShift(takeover: true, notificationsEnabled: true);
    await second.idle();
    expect(second.store.onShift, isTrue);
    expect(second.store.shift!.thisDevice, isTrue);

    expect(await first.word(first.store.pickedUp(d)), isNull);
    expect(first.store.senderHalt, SenderHalt.deviceMismatch);
    expect(first.store.shiftOnOtherDevice, isTrue);
    expect(first.store.pendingActions, hasLength(1));
    await run.applied(second, second.store.pickedUp(d));

    await first.store.startShift(takeover: true, notificationsEnabled: true);
    await first.refresh();
    expect(first.store.pendingActions, isEmpty);
    expect(first.store.issues, isEmpty);
    expect(first.store.delivery(d)!.state, DeliveryState.pickedUp);
  },
  'sign-out with a waiting action, then another courier on the phone':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckCourier botir = await run.server.courier(
          sardor.store,
          'Botir',
        );
        final CheckPhone phone = await run.onShift(sardor);
        final String d = await run.offered(phone, sardor);
        await phone.store.accept(d);
        await phone.idle();
        phone.line.cut = true;
        await phone.store.pickedUp(d);
        await phone.idle();
        await phone.store.signOut();
        phone.line.cut = false;
        await phone.client.auth.signOutUser();
        expect(phone.client.auth.user, isNull);

        await phone.signIn(botir);
        expect(phone.store.deliveries, isEmpty);
        expect(phone.store.pendingActions, isEmpty);
        expect(phone.store.othersWaiting, 1);
        await phone.store.startShift(notificationsEnabled: true);
        final String his = await run.offered(phone, botir);
        await phone.store.accept(his);
        await run.applied(phone, phone.store.pickedUp(his));
        expect(phone.store.othersWaiting, 1);
        await phone.signOut();

        // The phone has one installation id, now the other courier's: to the server this is another phone
        await phone.signIn(sardor);
        expect(phone.store.pendingActions, hasLength(1));
        expect(phone.store.shiftOnOtherDevice, isTrue);
        await phone.store.startShift(
          takeover: true,
          notificationsEnabled: true,
        );
        await phone.refresh();
        expect(phone.store.pendingActions, isEmpty);
        expect(phone.store.issues, isEmpty);
        expect(phone.store.othersWaiting, 0);
        expect(phone.store.delivery(d)!.state, DeliveryState.pickedUp);
      },
  'a session that is over ends the shift, and an unanswered offer goes back':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        await run.offered(phone, sardor);
        final String? first = phone.store.shift?.uuid;
        await phone.signOut();
        await phone.signIn(sardor);
        expect(phone.store.onShift, isFalse);
        expect(phone.store.deliveries, isEmpty);

        // The same when the courier did not ask for it: a copy of the token was used
        await phone.store.startShift(notificationsEnabled: true);
        expect(phone.store.shift!.uuid, isNot(first));
        await run.offered(phone, sardor);
        await run.tokenCopied(phone, sardor);
        expect(phone.store.session, CourierSession.expired);
        await phone.signIn(sardor);
        expect(phone.store.onShift, isFalse);
        expect(phone.store.deliveries, isEmpty);
      },
  'a session that is over leaves the accepted order, the shift waits with it':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final String first = await run.offered(phone, sardor);
        await phone.store.accept(first);
        await run.offered(phone, sardor);
        final String? shift = phone.store.shift?.uuid;
        await phone.signOut();
        await phone.signIn(sardor);
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.thisDevice, isTrue);
        expect(phone.store.shift!.needsReassign, isTrue);
        expect(phone.store.deliveries.single.uuid, first);
        expect(phone.store.delivery(first)!.state, DeliveryState.accepted);

        // On shift again: new offers come, and the shift goes on after the last order
        await phone.store.startShift(notificationsEnabled: true);
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.needsReassign, isFalse);
        final String second = await run.offered(phone, sardor);
        await run.applied(phone, phone.store.pickedUp(first));
        await run.applied(phone, phone.store.arrived(first));
        await run.applied(
          phone,
          phone.store.delivered(first, cashCollected: true),
        );
        await phone.refresh();
        expect(phone.store.onShift, isTrue);

        // A copy of the token was used; the courier goes on without starting the shift: it ends with the last order
        await phone.store.accept(second);
        await run.tokenCopied(phone, sardor);
        expect(phone.store.session, CourierSession.expired);
        await phone.signIn(sardor);
        expect(phone.store.shift!.needsReassign, isTrue);
        final String third = await run.server.give(sardor);
        await phone.refresh();
        expect(phone.store.delivery(third)!.state, DeliveryState.accepted);
        await run.server.cancel(third);
        await run.applied(phone, phone.store.pickedUp(second));
        await run.applied(phone, phone.store.arrived(second));
        await phone.refresh();
        expect(phone.store.shift!.needsReassign, isTrue);
        await run.applied(
          phone,
          phone.store.delivered(second, cashCollected: true),
        );
        await phone.refresh();
        expect(phone.store.onShift, isFalse);
      },
  'a blocked courier: nothing on the phone undoes it, unblocked they go on':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final String out = await run.offered(phone, sardor);
        await phone.store.accept(out);
        await run.applied(phone, phone.store.pickedUp(out));
        await phone.store.accept(await run.offered(phone, sardor));
        await run.offered(phone, sardor);
        final String shift = phone.store.shift!.uuid;

        await run.server.block(sardor);
        await expectLater(
          phone.store.startShift(notificationsEnabled: true),
          failure(ApiFailure.unauthorized),
        );
        expect(phone.store.session, CourierSession.expired);
        await expectLater(
          phone.signIn(sardor),
          throwsA(
            isA<ApiException>()
                .having((ApiException e) => e.statusCode, 'status', 403)
                .having(
                  (ApiException e) => e.reason,
                  'reason',
                  'account_blocked',
                ),
          ),
        );

        // Only the food on its way stayed theirs, and the shift waits for it: none of the attempts above went on with it
        await run.server.unblock(sardor);
        await phone.signIn(sardor);
        expect(phone.store.deliveries.single.uuid, out);
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.thisDevice, isTrue);
        expect(phone.store.shift!.needsReassign, isTrue);
        await expectLater(
          phone.store.startShift(notificationsEnabled: false),
          refusal(RefusalReason.notificationsRequired),
        );
        await phone.refresh();
        expect(phone.store.shift!.needsReassign, isTrue);

        await phone.store.startShift(notificationsEnabled: true);
        await phone.refresh();
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.needsReassign, isFalse);
        await run.offered(phone, sardor);
      },
  'the staff close every session: what was not picked up goes back':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        await phone.store.accept(await run.offered(phone, sardor));
        await run.offered(phone, sardor);
        await run.server.closeSessions(sardor);
        await phone.refresh();
        expect(phone.store.session, CourierSession.expired);
        await phone.signIn(sardor);
        expect(phone.store.onShift, isFalse);
        expect(phone.store.deliveries, isEmpty);

        // Also when the shift waited for it already: the courier had signed out
        await phone.store.startShift(notificationsEnabled: true);
        await phone.store.accept(await run.offered(phone, sardor));
        await phone.signOut();
        await run.server.closeSessions(sardor);
        await phone.signIn(sardor);
        expect(phone.store.onShift, isFalse);
        expect(phone.store.deliveries, isEmpty);

        // Food on its way stays, and it is no block: the courier goes on
        await phone.store.startShift(notificationsEnabled: true);
        final String out = await run.atCustomer(phone, sardor);
        await run.server.closeSessions(sardor);
        await phone.refresh();
        await phone.signIn(sardor);
        expect(phone.store.shift!.needsReassign, isTrue);
        await phone.store.startShift(notificationsEnabled: true);
        await run.applied(
          phone,
          phone.store.delivered(out, cashCollected: true),
        );
        await phone.refresh();
        expect(phone.store.onShift, isTrue);
        expect(phone.store.shift!.needsReassign, isFalse);
      },
  'the staff revoke the phone: the shift waits, and is taken over':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith();
        final CheckPhone phone = await run.onShift(sardor);
        final String out = await run.atCustomer(phone, sardor);
        await phone.store.accept(await run.offered(phone, sardor));
        final String shift = phone.store.shift!.uuid;
        // Another phone of theirs, without the shift: nothing happens to it
        final CheckPhone spare = await run.phone();
        await spare.signIn(sardor);
        await run.server.revokeDevice(spare, sardor);
        await phone.refresh();
        expect(phone.store.shift!.needsReassign, isFalse);
        expect(phone.store.deliveries, hasLength(2));

        await run.server.revokeDevice(phone, sardor);
        await phone.refresh();
        expect(phone.store.session, CourierSession.expired);
        // To the server it is another phone from now on
        await phone.signIn(sardor);
        expect(phone.store.deliveries.single.uuid, out);
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.needsReassign, isTrue);
        expect(phone.store.shiftOnOtherDevice, isTrue);
        await expectLater(
          phone.store.startShift(notificationsEnabled: true),
          refusal(RefusalReason.shiftOnOtherDevice),
        );
        await phone.store.startShift(
          takeover: true,
          notificationsEnabled: true,
        );
        await phone.refresh();
        expect(phone.store.shift!.uuid, shift);
        expect(phone.store.shift!.needsReassign, isFalse);
        await run.offered(phone, sardor);
      },
  'the store switches the app off and on': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.offered(phone, sardor);
    await app.accept(d);
    await run.applied(phone, app.pickedUp(d));
    await run.server.appOn(sardor.store, on: false);
    await phone.refresh();
    expect(app.refreshError!.reason, RefusalReason.courierAppOff);
    expect(app.deliveries.where((Delivery d) => d.hasPersonalData), isEmpty);
    expect(await phone.word(app.arrived(d)), isNull);
    expect(app.senderHalt, SenderHalt.refused);
    expect(app.pendingActions, hasLength(1));
    // A new sign-in is told the same
    final CheckPhone second = await run.phone();
    await expectLater(
      second.signIn(sardor),
      refusal(RefusalReason.courierAppOff),
    );
    await run.server.appOn(sardor.store, on: true);
    await phone.refresh();
    await phone.refresh();
    expect(app.pendingActions, isEmpty);
    expect(app.delivery(d)!.state, DeliveryState.atCustomer);
  },
  'the app is outdated: no new shift, the work goes on': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await run.offered(phone, sardor);
    await app.accept(d);
    await phone.idle();
    await run.server.minimumVersion('2.0.0');
    try {
      await app.refresh(unconditional: true);
      await phone.idle();
      expect(app.outdated!.reason, RefusalReason.appOutdated);
      expect(app.outdated!.updateUrl, isNotEmpty);
      expect(app.outdated!.minimumVersion, isNotEmpty);
      await expectLater(
        app.startShift(notificationsEnabled: true),
        refusal(RefusalReason.appOutdated),
      );
      // The delivery is finished with the old build
      await run.applied(phone, app.pickedUp(d));
      await run.applied(phone, app.arrived(d));
      await run.applied(phone, app.delivered(d, cashCollected: true));
      expect(app.delivery(d), isNull);
    } finally {
      await run.server.minimumVersion(null);
    }
    await app.refresh(unconditional: true);
    expect(app.outdated, isNull);
  },
  'starting and ending the shift': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.phone();
    final CourierStore app = await phone.signIn(sardor);
    // There never was one
    await expectLater(app.endShift(), refusal(RefusalReason.notFound));
    await expectLater(
      app.startShift(notificationsEnabled: false),
      refusal(RefusalReason.notificationsRequired),
    );
    await app.startShift();
    await phone.idle();
    // Also for one that is open already
    await expectLater(
      app.startShift(notificationsEnabled: false),
      refusal(RefusalReason.notificationsRequired),
    );
    final String offered = await run.offered(phone, sardor);
    final String accepted = await run.offered(phone, sardor);
    await app.accept(accepted);
    await phone.idle();
    await app.endShift();
    await phone.refresh();
    // What was not picked up went back to the store
    expect(app.deliveries, isEmpty);
    await expectLater(app.accept(offered), refusal(RefusalReason.notAssigned));
    // Pressed twice
    expect((await app.endShift()).isOpen, isFalse);
  },
  'without offers an order is assigned at once': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith(const <String, Object?>{
      'offer_mode': 'assign',
    });
    final CheckPhone phone = await run.phone();
    await phone.signIn(sardor);
    await phone.store.startShift(notificationsEnabled: false);
    final String d = await run.server.give(sardor, cash: false);
    await phone.refresh();
    expect(phone.store.delivery(d)!.state, DeliveryState.accepted);
    await run.applied(phone, phone.store.pickedUp(d));
  },
  'requests no build of the app should send': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.onShift(sardor);
    final String d = await run.offered(phone, sardor);

    expect((await phone.raw('POST', 'deliveries/$d/accept')).status, 400);
    const String key = '0198c0de-0000-7000-8000-00000000000a';
    expect(
      (await phone.raw('POST', 'deliveries/$d/accept', key: key)).status,
      200,
    );
    expect(
      (await phone.raw('POST', 'deliveries/$d/accept', key: key)).status,
      200,
    );
    expect(
      (await phone.raw(
        'POST',
        'deliveries/$d/accept',
        key: key,
        data: <String, Object?>{'other': 'body'},
      )).status,
      409,
    );
    expect(
      (await phone.raw(
        'POST',
        'deliveries/$d/decline',
        key: '0198c0de-0000-7000-8000-00000000000b',
        data: <String, Object?>{'reason': 'other'},
      )).status,
      422,
    );
    expect((await phone.raw('GET', 'nothing')).status, 404);

    Future<int> sync(Json body) async => (await phone.raw(
      'POST',
      'sync',
      data: <String, Object?>{
        'device_uuid': phone.device,
        'sent_at': isoUtc(phone.now()),
        ...body,
      },
    )).status;
    final Json good = phone.op(1, 'picked_up', d);
    expect(await sync(<String, Object?>{'ops': <Json>[]}), 422);
    expect(
      await sync(<String, Object?>{
        'ops': <Json>[good],
        'sent_at': 'yesterday',
      }),
      422,
    );
    for (final Json wrong in <Json>[
      <String, Object?>{...good, 'type': 'eaten'},
      <String, Object?>{...good, 'op_id': 'x'},
      <String, Object?>{...good, 'type': 'failed'},
      <String, Object?>{...good, 'type': 'delivered'},
      <String, Object?>{
        ...good,
        'payload': <String, Object?>{'lat': 41.0},
      },
      <String, Object?>{...good, 'occurred_at': '2027-01-15 10:00'},
    ]) {
      expect(
        await sync(<String, Object?>{
          'ops': <Json>[wrong],
        }),
        422,
        reason: '$wrong',
      );
    }
    expect(
      await sync(<String, Object?>{
        'ops': <Json>[good],
        'device_uuid': '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1aff',
      }),
      403,
    );
  },
  'ops in any order, twice, too old, of nobody': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckCourier botir = await run.server.courier(sardor.store, 'Botir');
    final CheckPhone phone = await run.onShift(sardor);
    final CheckPhone other = await run.onShift(botir);
    final String d = await run.offered(phone, sardor);
    await phone.store.accept(d);
    List<String> brief(List<Json> results) => <String>[
      for (final Json r in results)
        '${r['status']} ${r['reason'] ?? '-'}${r['delivery'] == null ? '' : ' +'}',
    ];
    const Duration old = Duration(hours: 73);

    expect(brief(await phone.ops(<Json>[phone.op(1, 'arrived', d)])), <String>[
      'rejected invalid_state +',
    ]);
    expect(
      brief(await phone.ops(<Json>[phone.op(2, 'picked_up', d, ago: old)])),
      <String>['rejected too_old +'],
    );
    // By `seq`, not by the place in the batch
    final Json picked = phone.op(3, 'picked_up', d);
    final Json arrived = phone.op(4, 'arrived', d);
    expect(brief(await phone.ops(<Json>[arrived, picked])), <String>[
      'applied - +',
      'applied - +',
    ]);
    expect(brief(await phone.ops(<Json>[picked])), <String>['duplicate - +']);
    // The op_id of another action
    expect(
      brief(
        await phone.ops(<Json>[
          phone.op(
            5,
            'delivered',
            d,
            id: '${picked['op_id']}',
            payload: const <String, Object?>{'cash_collected': true},
          ),
        ]),
      ),
      <String>['rejected invalid_state +'],
    );
    // Done already: its age does not matter
    expect(
      brief(await phone.ops(<Json>[phone.op(6, 'picked_up', d, ago: old)])),
      <String>['duplicate - +'],
    );
    // The op_id of another courier
    expect(
      brief(
        await other.ops(<Json>[
          other.op(1, 'picked_up', d, id: '${picked['op_id']}'),
        ]),
      ),
      <String>['rejected not_assigned'],
    );
    expect(
      brief(
        await phone.ops(<Json>[
          phone.op(7, 'picked_up', '0198c0de-1111-7000-8000-0000000fffff'),
        ]),
      ),
      <String>['rejected not_assigned'],
    );
    final String done = await run.atCustomer(phone, sardor);
    await run.applied(phone, phone.store.delivered(done, cashCollected: true));
    expect(
      brief(
        await phone.ops(<Json>[
          phone.op(80, 'arrived', done, ago: old),
          phone.op(
            81,
            'failed',
            done,
            ago: old,
            payload: const <String, Object?>{'reason': 'absent'},
          ),
          phone.op(82, 'returned', done),
        ]),
      ),
      <String>[
        'duplicate - +',
        'rejected invalid_state +',
        'rejected invalid_state +',
      ],
    );
  },
  'the cash, limit 0: refused with the sum, paid in, delivered, the pay kept':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{
            'cash_limit': '0.00',
            'pay_mode': 'delivery_fee',
            'end_shift_with_cash': 'block',
          },
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        expect(app.cash!.limit, '0.00');
        final String d = await run.server.give(sardor, fee: '10000.00');
        await phone.refresh();
        await app.accept(d);
        await phone.refresh();
        expect(app.cashDue(d), '40000.00');
        final ActionOutcome no = await run.rejected(
          phone,
          app.pickedUp(d),
          SyncRejectReason.cashLimit,
        );
        expect(no.data!['due'], '40000.00');
        expect(app.delivery(d)!.state, DeliveryState.accepted);

        // The staff are refused too: more than there is to take, and anything back while nothing is owed
        await expectLater(
          run.server.receiveCash(sardor, '40001.00'),
          _staffRefusal('exceeds_due'),
        );
        await expectLater(
          run.server.payOutCash(sardor, '1.00'),
          _staffRefusal('exceeds_credit'),
        );
        await run.server.receiveCash(sardor, '15000.00');
        await phone.refresh();
        expect(app.cash!.balance, '-15000.00');
        expect(app.cashDue(d), '25000.00');
        await run.rejected(phone, app.pickedUp(d), SyncRejectReason.cashLimit);
        await run.server.receiveCash(sardor, '25000.00');
        await phone.refresh();
        expect(app.cashDue(d), isNull);
        await run.applied(phone, app.pickedUp(d));
        await phone.refresh();
        expect(app.cash!.held, '40000.00');
        // Paid in for food that is in the hands: nothing to give back
        await expectLater(
          run.server.payOutCash(sardor, '1.00'),
          _staffRefusal('exceeds_credit'),
        );
        await run.applied(phone, app.arrived(d));
        await run.applied(phone, app.delivered(d, cashCollected: true));
        await phone.refresh();
        expect(app.cash!.balance, '0.00');
        expect(app.cash!.held, '0.00');
        expect(await app.loadCash(), isTrue);
        expect(
          app.cashEntries.map(
            (CashEntry e) => (e.type, e.amount, e.balanceAfter),
          ),
          <(CashEntryType, String, String)>[
            (CashEntryType.feeKept, '-10000.00', '0.00'),
            (CashEntryType.collected, '50000.00', '10000.00'),
            (CashEntryType.handover, '-25000.00', '-40000.00'),
            (CashEntryType.handover, '-15000.00', '-15000.00'),
          ],
        );
        final Earnings earned = (await app.loadEarnings())!;
        expect(earned.total, '10000.00');
        expect(earned.deliveries, 1);
        expect(earned.cashCollected, orderTotal);
        expect((await app.endShift()).isOpen, isFalse);
      },
  'the cash within the limit: the shift does not end before it is handed over':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{
            'cash_limit': orderTotal,
            'end_shift_with_cash': 'block',
          },
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.atCustomer(phone, sardor);
        // The limit is used up by the food of the first
        final String next = await run.offered(phone, sardor);
        await app.accept(next);
        await run.rejected(
          phone,
          app.pickedUp(next),
          SyncRejectReason.cashLimit,
        );
        await run.applied(phone, app.delivered(d, cashCollected: true));
        await phone.refresh();
        expect(app.cash!.balance, orderTotal);
        // Debt or food, it is the same limit
        await run.rejected(
          phone,
          app.pickedUp(next),
          SyncRejectReason.cashLimit,
        );
        await run.server.cancel(next);
        await phone.refresh();
        await expectLater(
          app.endShift(),
          throwsA(
            isA<CourierApiException>()
                .having(
                  (CourierApiException e) => e.reason,
                  'reason',
                  RefusalReason.cashInHand,
                )
                .having(
                  (CourierApiException e) => e.balance,
                  'balance',
                  orderTotal,
                ),
          ),
        );
        await run.server.receiveCash(sardor, orderTotal);
        await phone.refresh();
        expect(app.cash!.balance, '0.00');
        expect((await app.endShift()).isOpen, isFalse);
      },
  'over the limit without a connection: it goes through, and counts':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '0.00'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.offered(phone, sardor);
        await app.accept(d);
        final String next = await run.offered(phone, sardor);
        await app.accept(next);
        await phone.idle();
        phone.line.cut = true;
        await app.pickedUp(d);
        await app.arrived(d);
        await app.delivered(d, cashCollected: true);
        await phone.idle();
        phone.line.cut = false;
        // The answer is lost: the same ops go again and are booked once
        phone.line.loses = '/courier/sync';
        await phone.refresh();
        await app.syncNow();
        await phone.refresh();
        expect(app.pendingActions, isEmpty);
        expect(app.issues, isEmpty);
        expect(app.cash!.balance, orderTotal);
        final ActionOutcome no = await run.rejected(
          phone,
          app.pickedUp(next),
          SyncRejectReason.cashLimit,
        );
        expect(no.data!['due'], '100000.00');
        await run.server.receiveCash(sardor, orderTotal);
        await run.server.receiveCash(sardor, orderTotal);
        await run.applied(phone, app.pickedUp(next));
      },
  'food that did not reach the customer: paid back when it is back, owed when lost':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '0.00'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        Future<String> cancelledOnTheWay() async {
          final String d = await run.offered(phone, sardor);
          await app.accept(d);
          await run.server.receiveCash(sardor, orderTotal);
          await run.applied(phone, app.pickedUp(d));
          await run.server.cancel(d);
          await phone.refresh();
          await run.applied(phone, app.returned(d));
          return d;
        }

        final String back = await cancelledOnTheWay();
        // The courier says it is back; the store has not yet
        await phone.refresh();
        expect(app.cash!.held, orderTotal);
        await expectLater(
          run.server.payOutCash(sardor, orderTotal),
          _staffRefusal('exceeds_credit'),
        );
        await run.server.foodBack(back);
        await run.server.payOutCash(sardor, orderTotal);
        await phone.refresh();
        expect((app.cash!.balance, app.cash!.held), ('0.00', '0.00'));

        final String lost = await cancelledOnTheWay();
        await run.server.foodBack(lost, lost: true);
        await phone.refresh();
        expect((app.cash!.balance, app.cash!.held), ('0.00', '0.00'));
        await app.loadCash();
        expect(app.cashEntries.first.type, CashEntryType.goodsLost);
        expect(app.cashEntries.first.amount, orderTotal);
        // Which was which is said by the orders too
        await app.loadHistory();
        final Map<String, Delivery> over = <String, Delivery>{
          for (final Delivery d in app.history) d.uuid: d,
        };
        expect(over[lost]!.foodLostAt, isNotNull);
        expect(over[lost]!.foodLostCharged, orderTotal);
        expect(over[back]!.times.returnedAt, isNotNull);
        expect(over[back]!.foodLostAt, isNull);
        expect(over[back]!.foodLostCharged, isNull);
      },
  'the lost food of an order paid online is on nobody\'s account':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '0.00'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.atCustomer(phone, sardor, cash: false);
        await run.applied(phone, app.failed(d, reason: 'wrong_address'));
        await run.server.foodBack(d, lost: true);
        await phone.refresh();
        expect(app.delivery(d)!.foodLostAt, isNotNull);
        expect(app.delivery(d)!.foodLostCharged, isNull);
        await app.loadCash();
        expect(app.cashEntries, isEmpty);
      },
  'the store wrote the food off before the courier said it is back':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '100000.00'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.offered(phone, sardor);
        await app.accept(d);
        await run.applied(phone, app.pickedUp(d));
        await run.server.cancel(d);
        await phone.refresh();
        expect(app.delivery(d)!.mustReturnFood, isTrue);
        await run.server.foodBack(d, lost: true);
        final ActionOutcome said = (await phone.word(app.returned(d)))!;
        expect(said.status, SyncStatus.duplicate);
        expect(app.delivery(d), isNull);
        expect(app.lostFood(d)!.foodLostAt, isNotNull);
        expect(app.lostFood(d)!.foodLostCharged, orderTotal);
      },
  'the food was lost: the same courier takes the next one, and pays in for it again':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '0.00'},
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CourierStore app = phone.store;
        final String d = await run.offered(phone, sardor);
        await app.accept(d);
        await run.server.receiveCash(sardor, orderTotal);
        await run.applied(phone, app.pickedUp(d));
        await run.applied(phone, app.arrived(d));
        await run.server.pass(d, _wait);
        await run.applied(
          phone,
          app.failed(d, reason: 'absent', callAttempts: 1),
        );
        await run.server.foodBack(d, lost: true);
        await phone.refresh();
        expect(app.delivery(d)!.foodLostAt, isNotNull);
        expect(app.delivery(d)!.foodLostCharged, orderTotal);
        await run.server.reassign(d, sardor);
        await phone.refresh();
        expect(app.delivery(d)!.foodLostAt, isNull);
        expect(app.delivery(d)!.foodLostCharged, isNull);
        // On its way as before, but the food is taken from the store, and nobody has it to give away
        expect(app.delivery(d)!.startsAgain, isTrue);
        expect(app.cashDue(d), orderTotal);
        await run.rejected(phone, app.pickedUp(d), SyncRejectReason.cashLimit);
        await run.server.receiveCash(sardor, orderTotal);
        await run.applied(phone, app.pickedUp(d));
        expect(app.delivery(d)!.startsAgain, isFalse);
        await run.applied(phone, app.arrived(d));
        await run.applied(phone, app.delivered(d, cashCollected: true));
        await phone.refresh();
        // Two foods, and both are paid for
        expect((app.cash!.balance, app.cash!.held), ('0.00', '0.00'));
      },
  'given on the way, limit 0: the next one pays in first, the former has theirs back':
      (CheckRun run) async {
        final CheckCourier sardor = await run.courierWith(
          const <String, Object?>{'cash_limit': '0.00'},
        );
        final CheckCourier botir = await run.server.courier(
          sardor.store,
          'Botir',
        );
        final CheckPhone phone = await run.onShift(sardor);
        final CheckPhone other = await run.onShift(botir);
        final String d = await run.offered(phone, sardor);
        await phone.store.accept(d);
        await run.server.receiveCash(sardor, orderTotal);
        await run.applied(phone, phone.store.pickedUp(d));
        await run.server.reassign(d, botir);
        await other.refresh();
        expect(other.store.cashDue(d), orderTotal);
        await run.rejected(
          other,
          other.store.pickedUp(d),
          SyncRejectReason.cashLimit,
        );
        // Until then it is with the first one, and so is the money
        await expectLater(
          run.server.payOutCash(sardor, orderTotal),
          _staffRefusal('exceeds_credit'),
        );
        await run.server.receiveCash(botir, orderTotal);
        await run.applied(other, other.store.pickedUp(d));
        await run.server.payOutCash(sardor, orderTotal);
        await phone.refresh();
        expect(phone.store.cash!.balance, '0.00');
        await run.applied(other, other.store.arrived(d));
        await run.applied(other, other.store.delivered(d, cashCollected: true));
        await other.refresh();
        expect(other.store.cash!.balance, '0.00');
      },
  'nobody is signed in': (CheckRun run) async {
    final CheckCourier sardor = await run.courierWith();
    final CheckPhone phone = await run.phone();
    await expectLater(phone.store.api.me(), failure(ApiFailure.unauthorized));
    await phone.signIn(sardor);
    expect(phone.store.session, CourierSession.active);
  },
};

Matcher _staffRefusal(String reason) => throwsA(
  isA<StateError>().having(
    (StateError e) => e.message,
    'reason',
    contains(reason),
  ),
);

/// One scenario on one server: its phones, and the steps every scenario takes.
class CheckRun {
  CheckRun(this.server);

  final CheckServer server;
  final List<CheckPhone> phones = <CheckPhone>[];

  Future<CheckPhone> phone({
    CourierLiveChannel Function(RizqimClient client)? live,
    RefreshPlan? plan,
  }) async {
    final CheckPhone p = CheckPhone(
      server,
      uuidV7(DateTime.now()).replaceRange(14, 15, '4'),
      live: live,
      plan: plan,
    );
    phones.add(p);
    await p.boot();
    return p;
  }

  /// A courier of a new store.
  Future<CheckCourier> courierWith([
    Json settings = const <String, Object?>{},
  ]) async => server.courier(await server.store(settings), 'Sardor');

  /// The courier signed in on a new phone, the shift open there.
  Future<CheckPhone> onShift(
    CheckCourier courier, {
    CourierLiveChannel Function(RizqimClient client)? live,
    RefreshPlan? plan,
  }) async {
    final CheckPhone p = await phone(live: live, plan: plan);
    await p.signIn(courier);
    await p.store.startShift(notificationsEnabled: true);
    await p.idle();
    return p;
  }

  /// A new offer the phone has read.
  Future<String> offered(
    CheckPhone phone,
    CheckCourier courier, {
    bool cash = true,
  }) async {
    final String d = await server.give(courier, cash: cash);
    await phone.refresh();
    expect(phone.store.delivery(d)!.state, DeliveryState.offered);
    return d;
  }

  Future<String> atCustomer(
    CheckPhone phone,
    CheckCourier courier, {
    bool cash = true,
  }) async {
    final String d = await offered(phone, courier, cash: cash);
    await phone.store.accept(d);
    await applied(phone, phone.store.pickedUp(d));
    await applied(phone, phone.store.arrived(d));
    return d;
  }

  /// The refresh token the phone holds was spent long ago: its session is over.
  Future<void> tokenCopied(CheckPhone phone, CheckCourier courier) async {
    await server.expireAccess(courier);
    phone.line.loses = '/auth/refresh';
    await phone.refresh();
    await server.passSinceRefresh(courier, const Duration(days: 4));
    await phone.refresh();
  }

  Future<void> applied(CheckPhone phone, Future<QueuedAction> action) async {
    final ActionOutcome? o = await phone.word(action);
    expect('${o?.statusCode} ${o?.reasonCode}', 'applied null');
  }

  Future<ActionOutcome> rejected(
    CheckPhone phone,
    Future<QueuedAction> action,
    SyncRejectReason reason,
  ) async {
    final ActionOutcome? o = await phone.word(action);
    expect('${o?.statusCode} ${o?.reasonCode}', 'rejected ${reason.code}');
    await phone.store.acknowledgeIssue(phone.store.issues.last.opId);
    return o!;
  }

  Future<void> close() async {
    for (final CheckPhone p in phones) {
      await p.store.dispose();
      p.line.close(force: true);
    }
  }
}
