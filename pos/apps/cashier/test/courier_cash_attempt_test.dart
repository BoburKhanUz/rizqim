import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_cashier/src/features/courier_cash/courier_cash_attempt.dart';
import 'package:rizqim_cashier/src/shell/lost_request_memory.dart';

/// K2-P: which key and approval go out with each send, and when a request may be forgotten.
void main() {
  late LostRequestMemory memory;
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

  setUp(() {
    memory = LostRequestMemory()..ownedBy(3);
    sent = <(int, String, String?)>[];
    answers = <Object>[];
    keys = 0;
    prompts = 0;
    cancelPin = false;
  });

  CourierCashAttempt attempt() => CourierCashAttempt(
    direction: CourierCashDirection.receive,
    courierId: 41,
    memory: memory,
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
    expect(memory.length, 0);
  });

  test('a second press while it is on its way is the same request', () async {
    final Completer<PosCourierHandover> answer =
        Completer<PosCourierHandover>();
    var sends = 0;
    final CourierCashAttempt a = CourierCashAttempt(
      direction: CourierCashDirection.receive,
      courierId: 41,
      memory: memory,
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

  test('kept per courier and direction; another person starts clean', () async {
    answers = <Object>[lost];
    await run(attempt(), take);
    expect(
      CourierCashAttempt.unanswered(
        memory,
        CourierCashDirection.receive,
      ).map((int id, CourierCashRequest r) => MapEntry(id, r.courierName)),
      <int, String>{41: 'Sardor'},
    );
    expect(
      CourierCashAttempt.unanswered(memory, CourierCashDirection.payout),
      isEmpty,
    );
    memory.ownedBy(2);
    expect(attempt().pending, isNull);
  });
}
