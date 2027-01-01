import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/pos_scope.dart';
import '../banquets/cash_payout.dart';
import 'cashier_ui.dart';
import 'payment_messages.dart';
import 'receipts.dart';

/// Qaytarib bo'ladigan to'lov turlari (P3-35: avans va nasiya qismlari ham).
const List<String> refundableTenders = <String>[
  'cash',
  'card',
  'qr',
  'prepayment',
  'account',
  // P6-43: back to the certificate
  'voucher',
];

/// To'lovdan hali qaytarilmagan summa ([refunds] — schyotlar ro'yxatidagi qaytarishlar).
PosMoney refundLeft(PosPayment p, List<PosRefund> refunds) {
  if (p.status == 'refunded') return PosMoney.zero;
  final PosMoney left =
      p.amount -
      PosMoney.sum(
        refunds
            .where((PosRefund r) => r.paymentUuid == p.uuid)
            .map((PosRefund r) => r.amount),
      );
  return left.isNegative ? PosMoney.zero : left;
}

/// Schyotda qaytariladigan to'lov bormi.
bool hasRefundable(PosBill bill, List<PosRefund> refunds) => bill.payments.any(
  (PosPayment p) =>
      refundableTenders.contains(p.tender) && refundLeft(p, refunds).isPositive,
);

/// "Pulni qaytarish" for this bill: it is paid, or only its receipt never came and the server gives the money of such a
/// sale back too ([PosBill.waysOut]).
bool canRefundBill(PosBill bill, List<PosRefund> refunds) =>
    (bill.isPaid ||
        (bill.awaitingReceipt && (bill.waysOut?.refund ?? false))) &&
    hasRefundable(bill, refunds);

/// The till does not know what became of a refund of this bill: its answer never came.
bool refundUnanswered(PosScope scope, PosBill bill) => bill.payments.any(
  (PosPayment p) => CashPayout(scope, p.uuid).unanswered != null,
);

/// Qaytarilganda pul qayerga boradi (dialogdagi izoh): naqd kassadan chiqadi, karta va QR o'z yo'li bilan, avans
/// bronga, nasiya qarzdan ayiriladi (oxirgi ikkisida kassadan pul chiqmaydi).
///
/// [inCash] — karta (yoki qo'lda tasdiqlangan QR) to'lovi naqd qaytariladi: bank terminalida hech narsa qilinmaydi.
String refundEffect(
  String tender, {
  bool inCash = false,
  bool earlierSale = false,
  bool cashOffered = true,
  bool banquet = false,
}) => switch (tender) {
  'cash' => 'Naqd pul kassadan chiqadi (kassa qutisi ochiladi).',
  'card' when inCash =>
    "Pulni kassadan naqd bering. Bank terminalida bu to'lovni bekor qilmang va qaytarmang: aks holda mijoz pulni "
        "ikki marta oladi.",
  'card' =>
    "Bank terminalida «Qaytarish» amalini o'sha karta bilan bajaring: kassadan naqd chiqmaydi. "
        "${earlierSale ? "Oldingi kungi to'lovni bank terminali «Bekor qilish» bilan qaytarmaydi. " : ''}"
        "${cashOffered ? "Karta yonida bo'lmasa — naqd qaytaring." : ''}",
  'qr' when inCash =>
    "Pulni kassadan naqd bering. To'lov tizimi kabinetida bu to'lovni qaytarmang: aks holda mijoz pulni ikki marta "
        "oladi.",
  'qr' =>
    "Pul QR to'lovi yo'li bilan mijozga qaytadi: kassadan naqd chiqmaydi.",
  'prepayment' when banquet =>
    "Hozir kassadan pul chiqmaydi: summa tadbir zakladiga qaytadi. Keyin uni «Tadbirlar» → tadbir → «Yakuniy hisob» "
        "sahifasida mijozga bering.",
  'prepayment' =>
    "Kassadan pul chiqmaydi: summa bron zakladiga qaytadi. Keyin uni boshqa schyotga ishlatish, mijozga qaytarish "
        "yoki ushlab qolish mumkin (Bronlar bo'limida).",
  'account' =>
    "Kassadan pul chiqmaydi: summa mijozning nasiya qarzidan ayiriladi.",
  'voucher' => "Kassadan pul chiqmaydi: summa sertifikatga qaytadi (keyingi xaridda ishlatiladi).",
  _ => '',
};

/// Karta va QR to'lovini naqd qaytarish mumkin (provayder tasdiqlagan QR ni server rad etadi).
bool canRefundInCash(String tender) => tender == 'card' || tender == 'qr';

/// Pul qaytarish (POS_SPEC 2.10): to'lov yopilgan smenaniki ham bo'lishi mumkin (pul bugungi smenadan chiqadi). Qaysi to'lovdan (naqd, karta, QR, avans, nasiya), qancha, sabab;
/// `pos.refund` yoki menejer tasdig'i. Qaytarish cheki chop etiladi, naqdda kassa qutisi ochiladi. [refunds] — shu
/// buyurtmaning avvalgi qaytarishlari (to'lovdan qancha qolganini bilish uchun).
///
/// Wave X (audit au3 M1), [reversal]: a payment on a bill that is NOT fully paid (a part payment: the guest left, the
/// wrong tender) is given back whole by the same request: the amount is fixed, there is no refund receipt (the bill
/// has no sale receipt; `fiscal.status` = `not_required`), the bill left without a payment is voided on the server.
Future<PosRefund?> showRefundDialog(
  BuildContext context, {
  required PosBill bill,
  PosOrder? order,
  List<PosRefund> refunds = const <PosRefund>[],
  bool reversal = false,
}) => showScopedDialog<PosRefund>(
  context,
  (BuildContext _) => _RefundDialog(
    bill: bill,
    order: order,
    refunds: refunds,
    reversal: reversal,
  ),
);

/// Wave X: the bill is still being paid (open or printed, its payments not covering it) and holds a payment that can
/// be given back: "To'lovni qaytarish" reverses it whole.
bool canReversePayment(PosBill bill, List<PosRefund> refunds) =>
    !bill.isPaid &&
    bill.status != 'void' &&
    bill.dueAmount.isPositive &&
    hasRefundable(bill, refunds);

class _RefundDialog extends StatefulWidget {
  const _RefundDialog({
    required this.bill,
    this.order,
    this.refunds = const <PosRefund>[],
    this.reversal = false,
  });

  final PosBill bill;
  final PosOrder? order;
  final List<PosRefund> refunds;
  final bool reversal;

  @override
  State<_RefundDialog> createState() => _RefundDialogState();
}

class _RefundDialogState extends State<_RefundDialog> {
  late final List<PosPayment> _payments = <PosPayment>[
    for (final PosPayment p in widget.bill.payments)
      if (refundableTenders.contains(p.tender) && _left(p).isPositive) p,
  ];
  late PosPayment? _payment = _payments.isEmpty ? null : _payments.first;
  late final TextEditingController _amount = TextEditingController(
    text: moneyText(_payment == null ? null : _left(_payment!)),
  );
  final TextEditingController _reason = TextEditingController();
  String? _error;
  bool _busy = false;

  /// The dialog was opened again and shows a refund whose answer never came ([CashPayout], kept while the till runs, by
  /// payment): the very same one goes again, the money is not given twice.
  bool _restored = false;
  bool _started = false;

  /// Review P6 wave 4 (C2): the provider did not answer (409 `qr_refund_unknown`): "Holatni tekshirish" sends the same
  /// refund again — the server asks the provider's status first ("already reversed" is recorded as the refund).
  bool _unknown = false;

  /// Review L (LH 4): a card (or hand-confirmed QR) payment given back in cash.
  bool _inCash = false;

  /// The server's drawer holds less than the refund (409 `not_enough_cash`): what it should hold. A warning — the
  /// cashier who has the money presses once more; the manager's approval of the refused try still stands.
  PosMoney? _short;
  String? _shortToken;

  /// Bill paid before this till's shift was opened: the money goes out of today's shift.
  bool get _earlierSale {
    final DateTime? paid = widget.bill.paidAt;
    final DateTime? opened = PosScope.of(context).session.shift?.openedAt;
    return paid != null && opened != null && paid.isBefore(opened);
  }

  void _forgetShort() {
    _short = null;
    _shortToken = null;
  }

  static const List<String> _presets = <String>[
    'Taom sifatsiz',
    "Xato to'lov",
    'Mijoz voz kechdi',
  ];

  PosMoney _left(PosPayment p) => refundLeft(p, widget.refunds);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final PosScope scope = PosScope.of(context);
    for (final PosPayment p in _payments) {
      final PayoutBody? kept = CashPayout(scope, p.uuid).unanswered;
      if (kept == null) continue;
      _payment = p;
      _amount.text = moneyText(PosMoney.tryParse(kept['amount']));
      _reason.text = '${kept['reason']}';
      _inCash = kept['in_cash'] == true;
      _restored = true;
      return;
    }
  }

  @override
  void dispose() {
    _amount.dispose();
    _reason.dispose();
    super.dispose();
  }

  /// The refunds of [ask]'s payment with its sum and reason, by the server's list.
  static int _same(PayoutBody ask, List<PosRefund> refunds) => refunds
      .where(
        (PosRefund r) =>
            r.paymentUuid == ask['payment'] &&
            r.amount.toApiString() == ask['amount'] &&
            r.reason == ask['reason'],
      )
      .length;

  Future<void> _submit() async {
    final PosPayment? p = _payment;
    // A reversal is always the whole of what is left of the payment
    final PosMoney? amount = widget.reversal && p != null
        ? _left(p)
        : parseMoney(_amount.text);
    final String reason = _reason.text.trim();
    final PosScope scope = PosScope.of(context);
    final bool inCash = p != null && _inCash && canRefundInCash(p.tender);
    final PayoutBody ask = <String, Object?>{
      'payment': p?.uuid,
      'amount': amount?.toApiString(),
      'reason': reason,
      'in_cash': inCash,
      'shift_uuid': scope.session.shift?.uuid,
      'words': '${amount?.format()} qaytarish ($reason)',
    };
    ask['before'] = _same(ask, widget.refunds);
    final CashPayout payout = CashPayout(scope, p?.uuid ?? '');
    setState(() {
      _error = p == null
          ? "To'lovni tanlang."
          : (amount == null || !amount.isPositive)
          ? 'Summani kiriting.'
          : amount > _left(p) && !payout.isKept(ask)
          ? "Qaytarish to'lovdan qolganidan (${_left(p).format()}) ko'p bo'lmaydi."
          : reason.isEmpty
          ? 'Sababini yozing.'
          : null;
    });
    if (_error != null) return;
    setState(() {
      _busy = true;
      _unknown = false;
    });
    final bool shortOk = _short != null;
    String? used;
    PayoutBody sent = ask;
    try {
      final bool go = await payout.clear(
        context,
        ask,
        notDone: (PayoutBody kept) async {
          final List<PosRefund> now = (await scope.data.billing.bills(
            widget.bill.orderUuid,
          )).refunds;
          return _same(kept, now) > (kept['before'] as int? ?? 0)
              ? null
              : '${kept['words']}';
        },
      );
      if (!mounted) return;
      if (!go) {
        setState(() => _busy = false);
        return;
      }
      final PosRefund? refund = await payout.send<PosRefund>(
        context,
        body: () => ask,
        shortOk: shortOk,
        approvalToken: _shortToken,
        request: (PayoutBody body, String? token, String key) {
          used = token;
          sent = body;
          return scope.data.billing.refund(
            paymentUuid: '${body['payment']}',
            amount: PosMoney.parse('${body['amount']}'),
            reason: '${body['reason']}',
            shiftUuid: body['shift_uuid'] as String?,
            inCash: body['in_cash'] == true,
            cashShortOk: body['cash_short_ok'] == true,
            approvalToken: token,
            idempotencyKey: key,
          );
        },
      );
      if (!mounted || refund == null) return;
      if (sent['in_cash'] == true && refund.method != 'cash') {
        // A server of before knows no cash refund of a card payment: it wrote a card refund, so cash must stay
        await _notInCash(refund);
        if (!mounted) return;
      }
      // What was pressed now is another one: the cashier gives what the first says
      final String first = CashPayout.sameChoice(sent, ask)
          ? ''
          : "Avvalgi so'rov bajarilgan ekan: ${sent['words']}. ";
      // The whole sale went back before its receipt was registered: no receipt of either will be sent
      final bool neverReceipted =
          refund.fiscal.isWithdrawn ||
          (refund.fiscal.status == 'not_required' &&
              !widget.reversal &&
              widget.bill.awaitingReceipt);
      if (neverReceipted) {
        if ((refund.method ?? p!.tender) == 'cash') {
          ReceiptPrinter(scope).openDrawer();
        }
        showPosMessage(
          context,
          "$first${_elsewhere(refund, p!) ?? 'Pul qaytarildi.'} Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi.",
        );
        Navigator.pop(context, refund);
        return;
      }
      if (refund.fiscal.status == 'not_required') {
        // Wave X: a payment reversed on an unpaid bill: no refund receipt exists or will come. Cash leaves the
        // drawer all the same
        if ((refund.method ?? p!.tender) == 'cash') {
          ReceiptPrinter(scope).openDrawer();
        }
        final String said = switch (refund.method ?? p!.tender) {
          _ when _elsewhere(refund, p!) != null => _elsewhere(refund, p)!,
          'cash' =>
            "${refund.amount.format()} mijozga qaytarildi (kassadan). Qaytarish cheki chiqmaydi: schyot "
                "to'lanmagan edi.",
          _ =>
            "${refund.amount.format()} qaytarildi. Qaytarish cheki chiqmaydi: schyot to'lanmagan edi.",
        };
        showPosMessage(context, '$first$said');
        Navigator.pop(context, refund);
        return;
      }
      final PosFiscalReceiptDetail? detail = await receiptOf(
        scope.data,
        refund.fiscal,
      );
      final ReceiptPrinter printer = ReceiptPrinter(scope);
      final bool fiscalMode = await printer.fiscalModeOf(
        detail,
        status: refund.fiscal.status,
      );
      if (!mounted) return;
      final FiscalReceipt doc = refundReceiptOf(
        fiscalMode: fiscalMode,
        refund: refund,
        detail: detail,
        order: widget.order,
        header: printer.header,
        now: scope.services.now(),
        cashier: printer.cashier,
      );
      await printer.submitReceipt(
        context,
        doc,
        openDrawer: refund.method == 'cash',
      );
      if (!mounted) return;
      final String? elsewhere = _elsewhere(refund, p!);
      showPosMessage(
        context,
        refund.fiscal.waitsForSale
            ? "$first${elsewhere ?? 'Pul qaytarildi.'} Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi."
            : '$first${elsewhere ?? '${refund.amount.format()} qaytarildi.'}',
      );
      Navigator.pop(context, refund);
    } on PosApprovalCancelled {
      if (mounted) setState(() => _busy = false);
    } on Object catch (e) {
      if (e is PosNetworkException ||
          (e is PosException && payout.unanswered != null)) {
        if (mounted) {
          setState(() {
            _busy = false;
            _error = "Aloqa yo'q: qaytarish holati noma'lum. Qayta yuborish xavfsiz — ikki marta qaytarilmaydi.";
          });
        }
        return;
      }
      // P3-35: the shift closed meanwhile (nothing refunded): the top bar shows the shift as it is now
      if (e is PosConflict && e.reason == PosReasons.shiftClosed) {
        unawaited(reloadShift(scope));
      }
      if (mounted) {
        setState(() {
          _busy = false;
          _unknown = e is PosConflict && e.reason == 'qr_refund_unknown';
          // Wave X: the server tells what is left of the payment (`reversal_must_be_full`, `left`): the dialog
          // takes that amount, the cashier confirms once more
          if (e is PosRejected && e.reason == 'reversal_must_be_full') {
            final PosMoney? left = PosMoney.tryParse(e.data['left']);
            if (left != null) _amount.text = moneyText(left);
          }
          // Review L (LH 4): a warning, never a dead end
          if (e is PosConflict && e.reason == 'not_enough_cash' && !shortOk) {
            _short = PosMoney.tryParse(e.data['expected_cash']);
            _shortToken = _short == null ? null : used;
            if (_short != null) return;
          }
          // Kept in the dialog: the cashier reads why (reverse_exceeds_*...) and picks another amount
          // P6-41: a QR payment is reversed by the provider (whole only; a refusal keeps it blocked, never cash)
          _error = switch (e) {
            final PosException x when paymentRefusalText(x) != null =>
              paymentRefusalText(x),
            final PosValidationException v => v.firstError,
            final PosException x => x.message,
            _ => null,
          };
        });
        if (e is! PosException) showPosError(context, e);
      }
    }
  }

  /// A payment that was no money at the till goes back to where it came from; `null`: cash, a card or a QR.
  String? _elsewhere(PosRefund refund, PosPayment p) {
    final String sum = refund.amount.format();
    return switch (refund.method ?? p.tender) {
      'prepayment' when widget.bill.isBanquet && !widget.reversal =>
        '$sum tadbir zakladiga qaytdi. Mijozga «Tadbirlar» → tadbir → «Yakuniy hisob» sahifasida bering.',
      'prepayment' => '$sum bron zakladiga qaytdi: kassadan pul chiqmadi.',
      'account' => 'Mijoz qarzi $sum ga kamaydi: kassadan pul chiqmadi.',
      // P6-43: back to the certificate, never cash
      'voucher' => '$sum sertifikatga qaytdi: kassadan pul chiqmadi.',
      _ => null,
    };
  }

  Future<void> _notInCash(PosRefund refund) => showDialog<void>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      title: const Text('Naqd bermang'),
      content: Text(
        "Server bu qaytarishni «${tenderLabel(refund.method ?? '')}» deb yozdi (${refund.amount.format()}). Pulni naqd "
        "bermang: o'sha to'lov yo'li bilan (bank terminali) qaytaring.",
      ),
      actions: <Widget>[
        RzButton(label: 'Tushundim', onPressed: () => Navigator.pop(context)),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosPayment? chosen = _payment;
    final PosMoney? short = _short;
    return AlertDialog(
      title: Text(widget.reversal ? "To'lovni qaytarish" : 'Pulni qaytarish'),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                widget.reversal
                    ? "Schyot hali to'liq to'lanmagan: undagi to'lov faqat to'liq qaytariladi. Qaytarish cheki "
                          "chiqmaydi (sotuv cheki hali yo'q). To'lovsiz qolgan schyot bekor bo'ladi va buyurtmani "
                          "qayta hisoblash, o'zgartirish yoki bekor qilish mumkin."
                    : widget.bill.awaitingReceipt
                    ? "Sotuv cheki hali chiqmagan, pulni shunday ham qaytarsa bo'ladi. Qaytarish cheki kerak bo'lsa, u "
                          "sotuv chekidan keyin o'zi yuboriladi."
                    : _earlierSale
                    ? "Bu schyot oldingi smenada to'langan. Pul bugungi ochiq smenadan qaytariladi; yopilgan smena va "
                          "uning Z hisoboti o'zgarmaydi. Qaytarish cheki asl sotuv chekiga bog'lanadi."
                    : "Naqd, karta, QR, bron zakladi yoki nasiya to'lovi qaytariladi. Qaytarish cheki asl sotuv "
                          "chekiga bog'lanadi.",
                key: const ValueKey<String>('refund-intro'),
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 12),
              if (_restored) ...<Widget>[
                const NoticeBanner(
                  key: ValueKey<String>('refund-unanswered'),
                  icon: Icons.sync_problem_rounded,
                  message:
                      "Oxirgi qaytarishning javobi kelmagan, u shu yerda turibdi. «Qaytarish»ni bosing: javobi "
                      "so'raladi, pul ikki marta qaytarilmaydi.",
                ),
                const SizedBox(height: 12),
              ],
              if (_payments.isEmpty)
                Text(
                  "Qaytariladigan to'lov yo'q.",
                  style: RzType.body.copyWith(color: c.fg),
                )
              else
                ChoiceRow<PosPayment>(
                  options: <PosPayment, String>{
                    for (final PosPayment p in _payments)
                      p: '${_tenderName(p.tender)} · ${_left(p).formatAmount()}',
                  },
                  selected: _payment,
                  onSelected: (PosPayment p) => setState(() {
                    _payment = p;
                    _amount.text = moneyText(_left(p));
                    _error = null;
                    _inCash = false;
                    _forgetShort();
                  }),
                ),
              // (a payment into a bill not paid yet was made just now: the guest and the card are here)
              if (chosen != null &&
                  !widget.reversal &&
                  canRefundInCash(chosen.tender)) ...<Widget>[
                const SizedBox(height: 12),
                ChoiceRow<bool>(
                  key: const ValueKey<String>('refund-how'),
                  options: <bool, String>{
                    false: chosen.tender == 'card'
                        ? 'Kartaga qaytarish'
                        : 'QR orqali qaytarish',
                    true: 'Naqd qaytarish',
                  },
                  selected: _inCash,
                  onSelected: (bool cash) => setState(() {
                    _inCash = cash;
                    _error = null;
                    _forgetShort();
                  }),
                ),
              ],
              if (_payment != null) ...<Widget>[
                const SizedBox(height: 12),
                NoticeBanner(
                  key: const ValueKey<String>('refund-effect'),
                  message: refundEffect(
                    _payment!.tender,
                    inCash: _inCash,
                    earlierSale: _earlierSale,
                    cashOffered: !widget.reversal,
                    banquet: widget.bill.isBanquet,
                  ),
                  icon: _payment!.tenderKind?.isMoneyReceived ?? true
                      ? Icons.info_outline_rounded
                      : Icons.money_off_rounded,
                  tone: StatusTone.info,
                ),
              ],
              const SizedBox(height: 12),
              if (widget.reversal)
                AmountRow(
                  key: const ValueKey<String>('reversal-amount'),
                  label: "Qaytariladi (to'liq)",
                  amount: _payment == null ? PosMoney.zero : _left(_payment!),
                  bold: true,
                )
              else
                MoneyField(
                  controller: _amount,
                  label: 'Qaytariladigan summa',
                  onChanged: short == null
                      ? null
                      : (_) => setState(_forgetShort),
                ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: <Widget>[
                  for (final String p in _presets)
                    ChoiceChip(
                      label: Text(p),
                      selected: _reason.text == p,
                      materialTapTargetSize: MaterialTapTargetSize.padded,
                      onSelected: (_) => setState(() => _reason.text = p),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              TextField(
                controller: _reason,
                decoration: const InputDecoration(labelText: 'Sabab'),
                onChanged: (_) => setState(() {}),
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  style: RzType.body.copyWith(color: c.dangerSoftFg),
                ),
              ],
              if (short != null) ...<Widget>[
                const SizedBox(height: 12),
                NoticeBanner(
                  key: const ValueKey<String>('refund-short'),
                  icon: Icons.warning_amber_rounded,
                  tone: StatusTone.warning,
                  message: shortDrawerText(short),
                ),
              ],
              if (_unknown) ...<Widget>[
                const SizedBox(height: 8),
                Align(
                  alignment: Alignment.centerLeft,
                  child: RzButton(
                    key: const ValueKey<String>('refund-check'),
                    label: 'Holatni tekshirish',
                    icon: Icons.refresh_rounded,
                    variant: RzButtonVariant.secondary,
                    onPressed: _busy ? null : _submit,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
      actions: <Widget>[
        RzButton(
          label: 'Bekor qilish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context),
        ),
        RzButton(
          label: short == null ? 'Qaytarish' : 'Baribir qaytarish',
          variant: RzButtonVariant.danger,
          onPressed: _payments.isEmpty || _busy ? null : _submit,
        ),
      ],
    );
  }
}

/// To'lov turining dialogdagi nomi (avans va nasiya — qaytarishda ma'nosi bilan).
String _tenderName(String tender) => switch (tender) {
  'prepayment' => 'Bron zakladi',
  'account' => 'Nasiya',
  _ => tenderLabel(tender),
};
