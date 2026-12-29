import '../http/pos_exceptions.dart';
import '../http/pos_http.dart';
import '../json.dart';
import '../orders/order_models.dart' show PosOpenOrder;
import 'online_order_models.dart';

/// Kassa navbatidagi onlayn buyurtmalar: qabul qilinmagan (`new`) Telegram va mobil buyurtmalar, qabul qilish va rad
/// etish (docs/API.md "Zal va xona hisobi", P3-26). Qabul qilingan buyurtma `GET /pos/orders?scope=open` ga o'tadi.
///
/// Qabul qilish — `orders.manage` (kassir ham); rad etish — `orders.cancel` yoki menejer tasdig'i
/// ([PosApprovalRequired] dan keyin `approvalToken` bilan).
class OnlineOrderRepository {
  OnlineOrderRepository(this._http);

  final PosHttp _http;

  /// Navbat qatoridagi onlayn karta (`online`); bo'lmasa qatorning o'zi.
  static PosOnlineOrder _card(PosJson row) {
    final PosJson? card = row.objOrNull('online');
    if (card == null) return PosOnlineOrder.fromJson(row);
    // P6-34: the row's queue number and pickup time (the card has neither) ride along in the card's raw
    return PosOnlineOrder.fromJson(
      PosJson.of(<String, Object?>{
        if (row['queue'] != null) 'queue': row['queue'],
        if (row['pickup'] != null) 'pickup': row['pickup'],
        ...card.map,
      }),
    );
  }

  static PosOnlineOrder _order(Object? data) => _card(dataObject(data));

  /// `GET /pos/orders?scope=incoming`: qabul kutayotgan onlayn buyurtmalar (eskisi birinchi).
  Future<List<PosOnlineOrder>> pending({int? branchId}) => _http.get(
    '/v1/pos/orders',
    (Object? data) => <PosOnlineOrder>[
      for (final Object? e in (data as List<Object?>?) ?? const <Object?>[])
        _card(PosJson.of(e)),
    ],
    query: <String, Object?>{'scope': 'incoming', 'branch_id': branchId},
  );

  /// `POST /pos/order-alerts/{uuid}/ack` (H2-P, docs/PHASE8_PLAN.md 6.2): "Ko'rdim" for an online order that was paid and
  /// accepted by itself; the phones of the store stop ringing. Needs `orders.manage` or `kitchen.manage`.
  ///
  /// Never throws, and a lost answer does not say that the till is offline: this must not get in the way of a sale.
  /// Safe to send again: the server changes nothing the second time.
  Future<PosOrderSeen> seen(String uuid) async {
    try {
      final PosResponse r = await _http.raw(
        'POST',
        '/v1/pos/order-alerts/$uuid/ack',
        reportFailure: false,
      );
      // A page that is not the server's (a Wi-Fi login) is no answer
      _http.decode(r, (Object? data) => dataObject(data).str('state'));
      return PosOrderSeen.done;
    } on PosException catch (e) {
      return switch (e.statusCode) {
        403 || 404 || 422 => PosOrderSeen.gone,
        _ => PosOrderSeen.later,
      };
    }
  }

  /// `POST /pos/orders/{uuid}/accept`: yangi onlayn buyurtmani qabul qilish.
  Future<PosOnlineOrder> accept(
    String uuid, {
    int? version,
    String? idempotencyKey,
  }) => _http.mutate(
    'POST',
    '/v1/pos/orders/$uuid/accept',
    _order,
    idempotencyKey: idempotencyKey,
    body: <String, Object?>{'version': ?version},
  );

  /// `POST /pos/orders/{uuid}/reject`: rad etish — mijoz o'qiydigan [reason] sababi, [note] izoh (bo'lmasa sababning
  /// nomi); `orders.cancel` yo'q kassir menejer tasdig'i [approvalToken] bilan.
  Future<PosOnlineOrder> reject(
    String uuid, {
    required PosRejectReason reason,
    String? note,
    String? approvalToken,
    int? version,
    String? idempotencyKey,
  }) => _http.mutate(
    'POST',
    '/v1/pos/orders/$uuid/reject',
    _order,
    idempotencyKey: idempotencyKey,
    body: <String, Object?>{
      'reason': note != null && note.trim().isNotEmpty
          ? note.trim()
          : reason.label,
      'cancel_reason': reason.wire,
      'approval_token': ?approvalToken,
      'version': ?version,
    },
  );
}

/// What came of [OnlineOrderRepository.seen].
enum PosOrderSeen {
  /// The alarm is answered: by this press, or by somebody before it.
  done,

  /// There is nothing to answer from this till: no such alarm, no permission, the store has no partner app.
  gone,

  /// Not now (no connection, too many requests, a server error): it may be pressed again.
  later,
}

/// H2-P: whether the phones of the store ring for this order until somebody says "Ko'rdim".
extension PosOpenOrderAlarm on PosOpenOrder {
  /// The row's `awaits_seen`: the order was paid online, accepted by itself, and nobody has seen it yet. The key is
  /// there only while that is so; without it (a store without the partner app, an older server) nothing is shown.
  bool get awaitsSeen => online != null && raw['awaits_seen'] == true;
}
