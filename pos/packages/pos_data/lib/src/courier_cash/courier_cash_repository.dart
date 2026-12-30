import 'dart:async';

import 'package:pos_core/pos_core.dart';

import '../http/pos_exceptions.dart';
import '../http/pos_http.dart';
import '../json.dart';
import '../offline/pos_offline.dart';
import '../offline/sync_models.dart';
import 'courier_cash_models.dart';

/// K2-P: the couriers' cash at the till (docs/PHASE7_K2_PLAN.md 2; fixtures `pos.courier_cash*`). Asked only when the
/// bootstrap says `features.courier_app` ([PosFeatures.courierApp]).
///
/// Refusals: [PosApprovalRequired] (`pos.cash_in_out`); [PosConflict] `shift_closed`, `busy` (nothing written: send it
/// again with the same key), `not_enough_cash` (`expected_cash`); [PosRejected] `exceeds_due` / `exceeds_credit`
/// (`max`), `nothing_to_hand_over`, `self_receive`.
class PosCourierCashRepository {
  PosCourierCashRepository(this._http, {this.offline});

  final PosHttp _http;
  final PosOffline? offline;

  /// How long [ofShift] may take: the block is information, nobody waits longer for it.
  static const Duration blockTimeout = Duration(seconds: 8);

  void _guard() {
    final PosOffline? o = offline;
    if (o == null || !o.active) return;
    throw PosOfflineUnavailable(
      o.store.hasPending
          ? "${o.store.pendingCount} ta yozuv hali serverga yuborilmagan: kuryer pulini hammasi yuborilgach qabul qilasiz."
          : "Internet yo'q: kuryer puli faqat internet tiklangach.",
      reason: 'offline_queue_not_empty',
    );
  }

  /// `GET /pos/courier-cash`: couriers with money on the account or an order to pay for.
  Future<List<PosCourierAccount>> accounts() => _http.get(
    '/v1/pos/courier-cash',
    (Object? data) => <PosCourierAccount>[
      for (final Object? e in data! as List<Object?>)
        PosCourierAccount.fromJson(PosJson.of(e, 'courier account')),
    ],
  );

  /// `POST /pos/courier-cash/{id}/receive`: [amount] was counted and goes into the open shift's drawer.
  Future<PosCourierHandover> receive(
    int courierId, {
    required PosMoney amount,
    required String shiftUuid,
    required String idempotencyKey,
    String? note,
    String? approvalToken,
  }) => _write(
    courierId,
    'receive',
    'counted_amount',
    amount,
    shiftUuid,
    idempotencyKey,
    note,
    approvalToken,
  );

  /// `POST /pos/courier-cash/{id}/payout`: [amount] goes from the drawer back to the courier.
  Future<PosCourierHandover> payout(
    int courierId, {
    required PosMoney amount,
    required String shiftUuid,
    required String idempotencyKey,
    String? note,
    String? approvalToken,
  }) => _write(
    courierId,
    'payout',
    'amount',
    amount,
    shiftUuid,
    idempotencyKey,
    note,
    approvalToken,
  );

  Future<PosCourierHandover> _write(
    int courierId,
    String action,
    String amountKey,
    PosMoney amount,
    String shiftUuid,
    String idempotencyKey,
    String? note,
    String? approvalToken,
  ) async {
    _guard();
    return _http.mutate(
      'POST',
      '/v1/pos/courier-cash/$courierId/$action',
      (Object? data) => PosCourierHandover.fromJson(dataObject(data)),
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        amountKey: amount.toApiString(),
        'note': note,
        'shift_uuid': shiftUuid,
        'approval_token': approvalToken,
      },
    );
  }

  /// `GET /pos/shifts/{uuid}/courier-cash`: the block beside the X or Z. It is not the till's connection check: a
  /// failure or a slow answer (over [timeout]) never puts the till into the limited mode, which would stop the Z.
  Future<PosShiftCourierCash> ofShift(
    String shiftUuid, {
    Duration timeout = blockTimeout,
  }) => _http
      .get(
        '/v1/pos/shifts/${Uri.encodeComponent(shiftUuid)}/courier-cash',
        (Object? data) => PosShiftCourierCash.fromJson(dataObject(data)),
        reportFailure: false,
      )
      .timeout(
        timeout,
        onTimeout: () => throw const PosNetworkException(
          message: "Kuryerlar puli haqidagi ma'lumot kelmadi.",
        ),
      );
}
