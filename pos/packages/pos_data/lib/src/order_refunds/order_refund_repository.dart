import 'package:pos_core/pos_core.dart';

import '../http/pos_exceptions.dart';
import '../http/pos_http.dart';
import '../json.dart';
import '../offline/pos_offline.dart';
import '../offline/sync_models.dart';

/// L wave: the cash of a marketplace order the store has to give back to the customer (`GET /pos/order-refunds`).
class PosOrderRefund {
  const PosOrderRefund({
    required this.orderUuid,
    required this.code,
    required this.amount,
    this.orderTotal = PosMoney.zero,
    this.customerName,
    this.onBill = false,
  });

  factory PosOrderRefund.fromJson(PosJson j) => PosOrderRefund(
    orderUuid: j.str('order_uuid'),
    code: j.strOrNull('short_code') ?? '',
    amount: j.money('amount'),
    orderTotal: j.money('order_total'),
    customerName: j.strOrNull('customer_name'),
    onBill: j.map['bill_refund'] == true,
  );

  final String orderUuid;
  final String code;

  /// What the customer gets now.
  final PosMoney amount;
  final PosMoney orderTotal;
  final String? customerName;

  /// Review LR, E1: a till took this money (an online pickup cancelled since). It goes back on the order's bill, out of
  /// today's shift; [PosOrderRefundRepository.pay] is refused (`till_money`).
  final bool onBill;
}

/// L wave: giving that cash back from the open shift's drawer. Online only: a till without the server does not know what
/// was decided. The server writes an order's refund once, whatever key it comes with.
///
/// Refusals: [PosApprovalRequired] (`pos.cash_in_out`); [PosConflict] `already_returned`, `nothing_to_return`,
/// `amount_changed` (`amount`), `not_enough_cash` (`expected_cash`), `shift_closed`, `till_money` ([PosOrderRefund.onBill]). An older server has no such route
/// ([PosNotFound]).
class PosOrderRefundRepository {
  PosOrderRefundRepository(this._http, {this.offline});

  final PosHttp _http;
  final PosOffline? offline;

  /// `GET /pos/order-refunds`. Not the till's connection check: a failure never puts the till into the limited mode.
  Future<List<PosOrderRefund>> owed() => _http.get(
    '/v1/pos/order-refunds',
    (Object? data) => <PosOrderRefund>[
      for (final Object? e in data! as List<Object?>)
        PosOrderRefund.fromJson(PosJson.of(e, 'order refund')),
    ],
    reportFailure: false,
  );

  /// `POST /pos/order-refunds/{uuid}/pay`: [amount] leaves the drawer.
  Future<void> pay(
    PosOrderRefund refund, {
    required String shiftUuid,
    String? idempotencyKey,
    String? approvalToken,
  }) async {
    final PosOffline? o = offline;
    if (o != null && o.active) {
      throw const PosOfflineUnavailable(
        "Pulni qaytarish faqat internet bor paytda: ro'yxat serverdan olinadi.",
        reason: 'offline_queue_not_empty',
      );
    }
    await _http.mutate<void>(
      'POST',
      '/v1/pos/order-refunds/${Uri.encodeComponent(refund.orderUuid)}/pay',
      (Object? _) {},
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        'amount': refund.amount.toApiString(),
        'shift_uuid': shiftUuid,
        'approval_token': approvalToken,
      },
    );
  }
}
