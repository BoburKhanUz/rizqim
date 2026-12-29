import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_cashier/src/features/courier_cash/courier_cash_attempt.dart';

/// K2-P: which key and approval go out with each send, and when a request may be forgotten.
void main() {
  late UnansweredCourierCash kept;
  late List<(int amount, String key, String? token)> sent;
  late List<Object> answers;
  late int keys;
  late int prompts;
  bool cancelPin = false;

  const PosCourierHandover done = PosCourierHandover(uuid: 'h');
  const CourierCashRequest take = CourierCashRequest(
    amount: PosMoney.som(85000),
    shiftUuid: 'shift-1',
    courierName: 'Sardor',
  );
  const CourierCashRequest less = CourierCashRequest(
    amount: PosMoney.som(50000),
    shiftUuid: 'shift-2',
    courierName: 'Sardor',
  );

  const CourierCashSlot slot = CourierCashSlot(
    7,
    CourierCashDirection.receive,
    41,
  );

  setUp(() {
    kept = UnansweredCourierCash();
    sent = <(int, String, String?)>[];
    answers = <Object>[];
    keys = 0;
    prompts = 0;
    cancelPin = false;
  });

  CourierCashAttempt attempt({int staffId = 3}) => CourierCashAttempt(
    slot: slot,
    staffId: staffId,
    kept: kept,
    newKey: () => 'key-${++keys}',
    send: (CourierCashRequest r, String key, String? token) async {
      sent.add((r.amount.wholeSom, key, token));
      final Object a = answers.removeAt(0);
      if (a is PosCourierHandover) return a;
      throw a;
    },
  );

  Future<ApprovalToken?> pin(String permission, PosException cause) async {
    expect(permission, PosPermissions.cashInOut);
    prompts++;
    return cancelPin
        ? null
        : ApprovalToken(
            token: 'pin-$prompts',
            permission: permission,
            approvedBy: const PosRef(id: 2, name: 'Malika'),
            expiresAt: DateTime.utc(2026),
          );
  }

  Future<Object?> run(CourierCashAttempt a, CourierCashRequest r) async {
    try {
      return await a.run(r, approve: pin);
    } on Object catch (e) {
      return e;
    }
  }

  PosConflict conflict(String? reason) =>
      PosConflict(message: '', statusCode: 409, reason: reason);
  const PosNetworkException lost = PosNetworkException(message: '');
  const PosApprovalRequired needsPin = PosApprovalRequired(
    message: '',
    statusCode: 403,
    reason: 'approval_required',
    data: <String, Object?>{'permission': 'pos.cash_in_out'},
  );
  PosApprovalRejected rejected(String reason) =>
      PosApprovalRejected(message: '', statusCode: 403, reason: reason);

  test('two confirmations are two keys', () async {
    answers = <Object>[done, done];
    final CourierCashAttempt a = attempt();
    await run(a, take);
    await run(a, take);
    expect(sent, <(int, String, String?)>[
      (85000, 'key-1', null),
      (85000, 'key-2', null),
    ]);
    expect(attempt().pending, isNull);
  });

  test('a second press while it is on its way is the same request', () async {
    final Completer<PosCourierHandover> answer =
        Completer<PosCourierHandover>();
    var sends = 0;
    final CourierCashAttempt a = CourierCashAttempt(
      slot: slot,
      kept: kept,
      newKey: () => 'k',
      send: (_, _, _) {
        sends++;
        return answer.future;
      },
    );
    final Future<CourierCashDone> one = a.run(take, approve: pin);
    final Future<CourierCashDone> two = a.run(take, approve: pin);
    // Already kept: the page may be left before the answer
    expect(a.pending?.amount, const PosMoney.som(85000));
    answer.complete(done);
    expect((await one).handover, same(done));
    expect((await two).handover, same(done));
    expect(sends, 1);
  });

  for (final (String name, PosException e) in <(String, PosException)>[
    ('no answer', lost),
    ('still running on the server', conflict(null)),
    ('a server error', const PosException(message: '', statusCode: 500)),
    ('a gateway timeout', const PosException(message: '', statusCode: 504)),
    (
      'an unreadable answer',
      const PosException(
        message: '',
        statusCode: 200,
        reason: ApiException.unexpectedResponse,
      ),
    ),
  ]) {
    test('$name: only the very same request goes again', () async {
      answers = <Object>[e, done];
      final CourierCashAttempt a = attempt();
      expect(await run(a, take), same(e));
      expect(a.pending?.amount, const PosMoney.som(85000));
      // Even when another sum and another shift are asked for, by a new page
      final CourierCashDone d =
          (await run(attempt(), less))! as CourierCashDone;
      expect(d.request.amount, const PosMoney.som(85000));
      expect(d.request.shiftUuid, 'shift-1');
      expect(sent, <(int, String, String?)>[
        (85000, 'key-1', null),
        (85000, 'key-1', null),
      ]);
      expect(attempt().pending, isNull);
    });
  }

  test('resend sends nothing when there is nothing unanswered', () async {
    expect(await attempt().resend(approve: pin), isNull);
    expect(sent, isEmpty);
  });

  test('an unanswered approved request goes again with its approval', () async {
    answers = <Object>[needsPin, lost, done];
    final CourierCashAttempt a = attempt();
    expect(await run(a, take), same(lost));
    await attempt().resend(approve: pin);
    expect(sent, <(int, String, String?)>[
      (85000, 'key-1', null),
      (85000, 'key-1', 'pin-1'),
      (85000, 'key-1', 'pin-1'),
    ]);
    expect(prompts, 1);
  });

  test('its approval ran out meanwhile: a new PIN, the same key', () async {
    answers = <Object>[needsPin, lost, rejected('approval_expired'), done];
    final CourierCashAttempt a = attempt();
    await run(a, take);
    await a.resend(approve: pin);
    expect(sent.last, (85000, 'key-1', 'pin-2'));
    expect(prompts, 2);
    expect(a.pending, isNull);
  });

  test('busy: the same key for the same sum, a new one for another', () async {
    answers = <Object>[conflict('busy'), conflict('busy'), done, done];
    final CourierCashAttempt a = attempt();
    await run(a, take);
    expect(a.pending, isNull, reason: 'nothing was written');
    await run(a, take);
    await run(a, less);
    await run(a, take);
    expect(sent.map((s) => (s.$1, s.$2)), <(int, String)>[
      (85000, 'key-1'),
      (85000, 'key-1'),
      (50000, 'key-2'),
      (85000, 'key-3'),
    ]);
  });

  for (final PosException e in <PosException>[
    conflict('shift_closed'),
    conflict('not_enough_cash'),
    const PosRejected(message: '', statusCode: 422, reason: 'exceeds_due'),
    const PosValidationException(message: '', statusCode: 422),
    rejected('approver_not_allowed'),
    const PosForbidden(message: '', statusCode: 403, reason: 'courier_app_off'),
    const PosException(message: '', statusCode: 501, reason: 'not_implemented'),
    const PosException(message: '', statusCode: 429),
    const PosOfflineUnavailable('offline'),
  ]) {
    test('${e.reason ?? e.statusCode}: over, the next is a new one', () async {
      answers = <Object>[e, done];
      final CourierCashAttempt a = attempt();
      expect(await run(a, take), same(e));
      expect(a.pending, isNull);
      await run(a, take);
      expect(sent.last.$2, 'key-2');
    });
  }

  test('what the server refuses before it looks the key up does not settle an unanswered request', () async {
    const List<PosException> early = <PosException>[
      PosOfflineUnavailable('offline'),
      PosException(message: '', statusCode: 401),
      PosForbidden(message: '', statusCode: 403, reason: 'courier_app_off'),
      PosException(message: '', statusCode: 429),
      PosException(message: '', statusCode: 501, reason: 'not_implemented'),
      PosConflict(message: '', statusCode: 409, reason: 'busy'),
    ];
    answers = <Object>[lost, ...early, conflict('shift_closed')];
    final CourierCashAttempt a = attempt();
    await run(a, take);
    for (final PosException _ in early) {
      await run(a, take);
      expect(a.pending, isNotNull);
    }
    // From behind the record of keys: it was not written
    await run(a, take);
    expect(a.pending, isNull);
    expect(sent.map((s) => s.$2).toSet(), <String>{'key-1'});
  });

  test('the PIN window closed: nothing kept', () async {
    cancelPin = true;
    answers = <Object>[needsPin];
    final CourierCashAttempt a = attempt();
    expect(await run(a, take), isA<PosApprovalCancelled>());
    expect(a.pending, isNull);
    expect(sent, hasLength(1));
  });

  test('approvals that keep running out are not asked for ever', () async {
    answers = <Object>[
      needsPin,
      for (var i = 0; i < 9; i++) rejected('approval_used'),
    ];
    expect(await run(attempt(), take), isA<PosApprovalRejected>());
    expect(prompts, CourierCashAttempt.maxPrompts);
  });

  test(
    'kept per store, direction and courier; whoever sends it again',
    () async {
      answers = <Object>[lost, done];
      await run(attempt(), take);
      expect(
        kept
            .of(7, CourierCashDirection.receive)
            .map((int id, CourierCashSending s) => MapEntry(id, s.key)),
        <int, String>{41: 'key-1'},
      );
      expect(kept.of(7, CourierCashDirection.payout), isEmpty);
      expect(kept.of(8, CourierCashDirection.receive), isEmpty);
      await run(attempt(staffId: 2), less);
      expect(sent.map((s) => (s.$1, s.$2)), <(int, String)>[
        (85000, 'key-1'),
        (85000, 'key-1'),
      ]);
      expect(attempt().pending, isNull);
    },
  );

  test(
    '`busy` after a lost answer: neither another sum nor another key',
    () async {
      answers = <Object>[lost, conflict('busy'), done, done];
      await run(attempt(), take);
      await run(attempt(), less);
      expect(attempt().pending?.amount, const PosMoney.som(85000));
      await run(attempt(), less);
      expect(attempt().pending, isNull);
      await run(attempt(), less);
      expect(sent.map((s) => (s.$1, s.$2)), <(int, String)>[
        (85000, 'key-1'),
        (85000, 'key-1'),
        (85000, 'key-1'),
        (50000, 'key-2'),
      ]);
    },
  );

  test("one's own money: the sender is refused before the key, the approver after it", () async {
    const PosRejected own = PosRejected(
      message: '',
      statusCode: 422,
      reason: 'self_receive',
    );
    answers = <Object>[lost, own, own];
    await run(attempt(), take);
    await run(attempt(staffId: 41), take);
    expect(attempt().pending, isNotNull);
    await run(attempt(), take);
    expect(attempt().pending, isNull);
  });

  test('a shift or a courier the server does not find: a first send is over, an unanswered one is not', () async {
    const PosNotFound none = PosNotFound(
      message: '',
      statusCode: 404,
      reason: 'not_found',
    );
    answers = <Object>[none, lost, none];
    await run(attempt(), take);
    expect(attempt().pending, isNull);
    await run(attempt(), take);
    await run(attempt(), take);
    expect(attempt().pending, isNotNull);
  });

  test(
    'the late answer to an earlier one does not take a newer one away',
    () async {
      final Completer<PosCourierHandover> slow =
          Completer<PosCourierHandover>();
      final CourierCashAttempt first = CourierCashAttempt(
        slot: slot,
        kept: kept,
        newKey: () => 'key-0',
        send: (_, _, _) => slow.future,
      );
      final Future<CourierCashDone> late = first.run(take, approve: pin);
      // The page was left and opened again: the same request, answered
      answers = <Object>[done, lost];
      await run(attempt(), take);
      await run(attempt(), less);
      slow.complete(done);
      await late;
      expect(attempt().pending?.amount, const PosMoney.som(50000));
    },
  );
}
