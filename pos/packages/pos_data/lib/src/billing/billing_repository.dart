import 'package:pos_core/pos_core.dart';
import 'package:rizqim_api/rizqim_api.dart' show AuthScope;

import '../fiscal/fiscal_receipt_models.dart';
import '../http/pos_exceptions.dart';
import '../http/pos_http.dart';
import '../lan/pos_lan_route.dart';
import '../offline/pos_offline.dart';
import '../offline/sync_models.dart';
import 'bill_print_request.dart';
import 'billing_models.dart';

/// Schyot, to'lov, yopish va qaytarish (docs/API.md, "Schyot, to'lov va smena (P3-18)"). Yupqa qatlam: P3-22 kerakli
/// joyini kengaytiradi. Har o'zgartiruvchi so'rovda `Idempotency-Key` (`PosOrderRepository` dagi qoida).
///
/// P3-31: [offline] berilgan bo'lsa — cheklangan rejimda bitta schyot, schyotni chop etish (pre-check), naqd va karta
/// to'lovi va yopish navbat orqali; sotuv cheki internet tiklangach chiqadi (`fiscal.status: offline`). Bo'lish,
/// qaytarish, avans va nasiya — internet bilan.
class BillingRepository {
  BillingRepository(this._http, {this.offline});

  final PosHttp _http;
  final PosOffline? offline;

  /// P6 lokal ko'prik (ofitsiant): `lan` rejimida schyot, to'lov, yopish va qaytarish yo'q — ular faqat kassaning
  /// o'zida (masofadan to'lov yo'q); schyotni qayta chiqarish ham faqat internet bilan (menejer PIN va jurnal
  /// serverda). Hammasi [PosOfflineUnavailable].
  PosLanRoute? lan;

  bool get _limited => offline?.active ?? false;

  /// `lan` rejimida: amal faqat kassada yoki internet bilan.
  void _notOnLan(String message) {
    if (lan?.active ?? false) {
      throw PosOfflineUnavailable(message, reason: 'not_allowed_on_lan');
    }
  }

  static const String _tillOnly =
      "Internet yo'q: schyot va to'lov faqat kassada.";

  /// Oflayn ochilgan buyurtma yoki schyotning server uuid'i (sinxronlangandan keyin), bo'lmasa o'zi.
  String _id(String uuid) => offline?.store.resolve(uuid) ?? uuid;

  void _onlineOnly(String what) {
    if (_limited) {
      throw PosOfflineUnavailable(
        "Internet yo'q: $what faqat internet tiklangach.",
      );
    }
  }

  bool _waysOut = false;

  /// This server has the ways out of a missing receipt (`fiscal.refused_ways_out`), as seen on a receipt it answered with
  /// ([PosFiscalReceiptDetail.knowsWaysOut]): a bill whose receipt was never written (our own check refused it) carries
  /// none to tell by (but a newer server's `ways_out`). `false` until one is seen: nothing new is offered.
  bool get fiscalWaysOut => _waysOut;

  void _notice(Iterable<PosBill> bills) {
    for (final PosBill b in bills) {
      final PosFiscalReceiptDetail? r = b.fiscal.receipt;
      if (b.waysOut != null) {
        _waysOut = true;
      } else if (r != null) {
        _waysOut = r.knowsWaysOut;
      }
    }
  }

  PosBilling _billing(Object? data) {
    final PosBilling b = PosBilling.fromJson(dataObject(data));
    _notice(b.bills);
    return b;
  }

  PosBillResult _result(Object? data) {
    final PosBillResult r = PosBillResult.fromJson(dataObject(data));
    _notice(<PosBill>[r.bill]);
    return r;
  }

  /// `GET /pos/orders/{uuid}/bills` ([all] — bekor qilingan schyotlar ham).
  Future<PosBilling> bills(String orderUuid, {bool all = false}) async {
    _notOnLan(_tillOnly);
    final PosOffline? o = offline;
    if (o != null && o.active) return o.billing(orderUuid);
    Object? raw;
    try {
      final PosBilling b = await _http.get(
        '/v1/pos/orders/${_id(orderUuid)}/bills',
        (Object? data) {
          raw = data;
          return _billing(data);
        },
        query: <String, Object?>{if (all) 'all': true},
      );
      if (o != null && !all) await o.captureBilling(_id(orderUuid), raw);
      return b;
    } on PosNetworkException {
      if (o != null) return o.billing(orderUuid);
      rethrow;
    }
  }

  /// `POST /pos/bills/{uuid}/print-request` (P6, A bosqichi): ofitsiantning "Schyotni qayta chiqarish"i. Server
  /// filialning chop etuvchi kassasiga `bill.print_requested` yuboradi; schyotning nusxa hisobi o'zgarmaydi.
  /// `pos.reprint_bill` yoki menejer tasdig'i ([approvalToken]) kerak (403 `approval_required`).
  Future<PosBillPrintAck> requestPrint(
    String billUuid, {
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(
      "Internet yo'q: schyotni qayta chiqarish faqat internet bilan (yoki kassaning o'zida).",
    );
    _onlineOnly('schyotni qayta chiqarish');
    return _http.mutate(
      'POST',
      '/v1/pos/bills/${_id(billUuid)}/print-request',
      (Object? data) => PosBillPrintAck.fromJson(dataObject(data)),
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{'approval_token': ?approvalToken},
    );
  }

  /// Review P6 uskunalar/LAN (C2): `GET /pos/bill-print-requests` — shu kassa hali chiqarmagan schyot so'rovlari
  /// (oxirgi soat, ochiq buyurtmalar), schyot va buyurtmasi bilan. Terminalning o'z tokeni bilan: ekran qulflangan
  /// kassa ham o'qiydi. Internetsiz rejimda va `lan` da so'ralmaydi (bo'sh ro'yxat).
  Future<List<PendingBillPrint>> pendingPrintRequests() async {
    if (_limited || (lan?.active ?? false)) return const <PendingBillPrint>[];
    return _http.get('/v1/pos/bill-print-requests', (Object? data) {
      final Object? list = dataObject(data)['requests'];
      return <PendingBillPrint>[
        for (final Object? e in (list as List<Object?>?) ?? const <Object?>[])
          if (e is Map) PendingBillPrint.fromJson(e.cast<String, Object?>()),
      ];
    }, scope: AuthScope.terminal);
  }

  /// Review P6 uskunalar/LAN (C2): `POST /pos/bill-print-requests/{request_id}/printed` — kassa so'rovni chiqarishdan
  /// oldin oladi: `true` — shu kassa chiqaradi, `false` — boshqa kassa oldi (chiqarilmaydi), `null` — server bu
  /// so'rovni bilmaydi (kassa baribir chiqaradi). Aloqa xatosi — [PosException].
  Future<bool?> claimPrintRequest(String requestId) async {
    try {
      final PosResponse r = await _http.raw(
        'POST',
        '/v1/pos/bill-print-requests/$requestId/printed',
        scope: AuthScope.terminal,
        idempotent: false,
      );
      final Object? data = r.data;
      return data is Map ? data['claimed'] != false : true;
    } on PosNotFound {
      return null;
    }
  }

  /// `POST /pos/orders/{uuid}/bills`: schyot tuzish yoki bo'lish (buyurtmaning hali schyotga tushmagan qismidan).
  Future<PosBilling> createBills(
    String orderUuid, {
    required int version,
    PosSplit split = const PosSplit.single(),
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    final PosOffline? o = offline;
    if (o != null && o.active) {
      return _localBill(o, orderUuid, split, idempotencyKey);
    }
    try {
      Object? raw;
      final PosBilling made = await _http.mutate(
        'POST',
        '/v1/pos/orders/${_id(orderUuid)}/bills',
        (Object? data) {
          raw = data;
          return _billing(data);
        },
        idempotencyKey: idempotencyKey,
        body: <String, Object?>{
          'version': version,
          ...split.toJson(),
          'approval_token': ?approvalToken,
        },
      );
      // Kept: the bill can be paid and printed again if the network goes before the screen reloads it
      if (o != null) await o.captureBilling(_id(orderUuid), raw);
      return made;
    } on PosNetworkException catch (e) {
      // M5 S1: the bill (and the payment after it) never depends on the offline age limits
      if (o != null) {
        return _localBill(
          o,
          orderUuid,
          split,
          e.idempotencyKey ?? idempotencyKey,
        );
      }
      rethrow;
    }
  }

  static Future<PosBilling> _localBill(
    PosOffline o,
    String orderUuid,
    PosSplit split,
    String? key,
  ) {
    if (split.toJson()['mode'] != 'single') {
      throw const PosOfflineUnavailable(
        "Internet yo'q: hisobni bo'lish faqat internet tiklangach. Bitta schyot chiqaring.",
      );
    }
    return o.createBill(orderUuid, idempotencyKey: key);
  }

  /// `POST /pos/bills/{uuid}/print`: schyotni chiqarish (birinchisi buyurtmani qulflaydi; qayta — "NUSXA").
  Future<PosBillResult> printBill(
    String billUuid, {
    int? version,
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    final PosOffline? o = offline;
    // Offline the pre-check is printed from the till's own bill (the server never learns it was printed)
    if (o != null && o.active) return o.printBill(billUuid);
    return _http.mutate(
      'POST',
      '/v1/pos/bills/${_id(billUuid)}/print',
      _result,
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        'version': ?version,
        'approval_token': ?approvalToken,
      },
    );
  }

  /// `POST /pos/bills/{uuid}/payments`: bir yoki bir nechta to'lov turi. Wave X: an empty [tenders] settles a bill
  /// whose total is 0 (a 100% discount) with no payment and no receipt (`fiscal.status` = `not_required`); online
  /// only. A tender on such a bill: [PosRejected] `nothing_to_pay`. Jami qoldiqdan oshsa [PosRejected]
  /// `overpayment` (`data.due`); ochiq smena bo'lmasa [PosConflict] `shift_not_open`. Choy puli buyurtma
  /// ofitsiantidan boshqa xodimga ([tipStaffId]) — filialning choy puli lavozimidan va `tips.manage` yoki menejer
  /// tasdig'i ([tipApprovalToken]) bilan; internetsiz tasdiq yo'q: server uni ofitsiantga yozadi.
  Future<PosBillResult> pay(
    String billUuid, {
    required List<PosTenderInput> tenders,
    String? shiftUuid,
    int? version,
    String? approvalToken,
    String? idempotencyKey,
    int? tipStaffId,
    String? tipApprovalToken,
  }) async {
    _notOnLan(_tillOnly);
    final PosOffline? o = offline;
    if (o != null && o.active) {
      if (tenders.isEmpty) {
        // Wave X: a zero-total bill (a 100% discount) is closed by the server alone (no payment, no receipt, the
        // manager's discount checked online). Nothing is queued and the order stays as it is on the till.
        throw const PosOfflineUnavailable(
          "To'lovsiz yopish (100% chegirma) uchun internet kerak. Buyurtma saqlanib turibdi: internet tiklangach "
          "shu tugmani qayta bosing.",
        );
      }
      return o.pay(
        billUuid,
        tenders: tenders,
        shiftUuid: shiftUuid,
        idempotencyKey: idempotencyKey,
        tipStaffId: tipStaffId,
      );
    }
    Object? raw;
    final PosBillResult paid = await _http.mutate(
      'POST',
      '/v1/pos/bills/${_id(billUuid)}/payments',
      (Object? data) {
        raw = data;
        return _result(data);
      },
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        'tenders': <Map<String, Object?>>[
          for (final PosTenderInput t in tenders) t.toJson(),
        ],
        'shift_uuid': ?shiftUuid,
        'version': ?version,
        'approval_token': ?approvalToken,
        // P6-22: whom the tips go to (personal mode; else the order's waiter)
        'tip_staff_id': ?tipStaffId,
        // Review P6 wave 2 (S5): someone other than the order's waiter needs tips.manage or a manager's approval
        'tip_approval_token': ?tipApprovalToken,
      },
    );
    // Review L: the receipt can be copied without internet too
    if (o != null) await o.captureBillResult(raw);
    return paid;
  }

  /// `POST /pos/bills/{uuid}/fiscal-retry`: kutilayotgan sotuv chekini qayta so'rash (yangi chek chiqmaydi).
  Future<PosBillResult> fiscalRetry(
    String billUuid, {
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    _onlineOnly('fiskal chekni qayta so\'rash');
    return _fiscalRetry(billUuid, idempotencyKey: idempotencyKey);
  }

  Future<PosBillResult> _fiscalRetry(
    String billUuid, {
    String? idempotencyKey,
  }) => _http.mutate(
    'POST',
    '/v1/pos/bills/${_id(billUuid)}/fiscal-retry',
    _result,
    idempotencyKey: idempotencyKey,
    body: const <String, Object?>{},
  );

  /// `POST /pos/bills/{uuid}/fiscal-manual` (R1): the sale's receipt was made on another device ([terminal], [number],
  /// [issuedAt], the fiscal [sign] if the paper shows one). [amount] is the sale's. `pos.refund` or a manager's
  /// [approvalToken] ([PosApprovalAction.fiscalManualMark]). The receipt becomes issued, the bill paid, the order closes
  /// as after a late receipt. [PosConflict] `may_be_registered`: once more with [confirmMayBeRegistered] and a new key;
  /// `already_issued`: the provider holds ours, it is recorded and the bill is paid. Online only, never queued.
  Future<PosBillResult> fiscalManual(
    String billUuid, {
    required String terminal,
    required String number,
    required DateTime issuedAt,
    required PosMoney amount,
    required String reason,
    String? sign,
    bool confirmMayBeRegistered = false,
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    _onlineOnly("chekni qo'lda belgilash");
    Object? raw;
    final PosBillResult marked = await _http.mutate(
      'POST',
      '/v1/pos/bills/${_id(billUuid)}/fiscal-manual',
      (Object? data) {
        raw = data;
        return _result(data);
      },
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        'terminal': terminal,
        'number': number,
        // UTC with its "Z": the server refuses a time without an offset
        'issued_at': issuedAt.toUtc().toIso8601String(),
        'amount': amount.toApiString(),
        'reason': reason,
        'sign': ?sign,
        if (confirmMayBeRegistered) 'confirm_may_be_registered': true,
        'approval_token': ?approvalToken,
      },
    );
    final PosOffline? o = offline;
    if (o != null) await o.captureBillResult(raw);
    return marked;
  }

  /// `POST /pos/orders/{uuid}/close`: uzilib qolgan yopishni yakunlash. To'lanmagan — [PosConflict]
  /// `order_not_settled`.
  Future<PosBilling> closeOrder(String orderUuid, {String? idempotencyKey}) {
    _notOnLan(_tillOnly);
    final PosOffline? o = offline;
    if (o != null && o.active) {
      return Future<PosBilling>.value(o.billing(orderUuid));
    }
    return _closeOrder(orderUuid, idempotencyKey: idempotencyKey);
  }

  Future<PosBilling> _closeOrder(String orderUuid, {String? idempotencyKey}) =>
      _http.mutate(
        'POST',
        '/v1/pos/orders/${_id(orderUuid)}/close',
        _billing,
        idempotencyKey: idempotencyKey,
        body: const <String, Object?>{},
      );

  /// `POST /pos/payments/{uuid}/tender` (Review L, LH 3): xato kiritilgan to'lov turini to'g'rilash. Faqat to'lovni
  /// olgan smena ochiq ekan va faqat naqd, karta, QR orasida. [from] — kassa ko'rib turgan tur: shu orada boshqa odam
  /// o'zgartirgan bo'lsa [PosConflict] `tender_already_changed`. Internetsiz ishlamaydi: navbatga ham qo'yilmaydi.
  Future<PosBill> changeTender(
    String paymentUuid, {
    required String from,
    required PosTender to,
    required String reason,
    String? cardType,
    String? transactionId,
    String? cardLast4,
    String? reference,
    String? shiftUuid,
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    _onlineOnly("to'lov turini o'zgartirish");
    return _http.mutate(
      'POST',
      '/v1/pos/payments/${_id(paymentUuid)}/tender',
      (Object? data) => PosBill.fromJson(dataObject(dataObject(data)['bill'])),
      idempotencyKey: idempotencyKey,
      body: <String, Object?>{
        'from': from,
        'to': to.wire,
        'card_type': ?cardType,
        'transaction_id': ?transactionId,
        'card_last4': ?cardLast4,
        'reference': ?reference,
        'reason': reason,
        'shift_uuid': ?shiftUuid,
        'approval_token': ?approvalToken,
      },
    );
  }

  /// `POST /pos/refunds`: to'lovni qaytarish (`pos.refund` yoki tasdiq). To'lov yopilgan smenaniki ham bo'lishi mumkin:
  /// pul hozirgi ochiq smenadan chiqadi. [inCash] — karta (yoki qo'lda tasdiqlangan QR) to'lovini naqd qaytarish;
  /// [cashShortOk] — kassa hisobida pul yetmasa ham (409 `not_enough_cash` dan keyin kassir tasdiqlagan).
  Future<PosRefund> refund({
    required String paymentUuid,
    required PosMoney amount,
    required String reason,
    String? shiftUuid,
    bool inCash = false,
    bool cashShortOk = false,
    String? approvalToken,
    String? idempotencyKey,
  }) async {
    _notOnLan(_tillOnly);
    _onlineOnly('pulni qaytarish');
    return _refund(
      paymentUuid: paymentUuid,
      amount: amount,
      reason: reason,
      shiftUuid: shiftUuid,
      inCash: inCash,
      cashShortOk: cashShortOk,
      approvalToken: approvalToken,
      idempotencyKey: idempotencyKey,
    );
  }

  Future<PosRefund> _refund({
    required String paymentUuid,
    required PosMoney amount,
    required String reason,
    String? shiftUuid,
    bool inCash = false,
    bool cashShortOk = false,
    String? approvalToken,
    String? idempotencyKey,
  }) => _http.mutate(
    'POST',
    '/v1/pos/refunds',
    (Object? data) => PosRefund.fromJson(dataObject(data)),
    idempotencyKey: idempotencyKey,
    body: <String, Object?>{
      'payment_uuid': paymentUuid,
      'amount': amount.toApiString(),
      'reason': reason,
      'shift_uuid': ?shiftUuid,
      if (inCash) 'method': 'cash',
      if (cashShortOk) 'cash_short_ok': true,
      'approval_token': ?approvalToken,
    },
  );
}
