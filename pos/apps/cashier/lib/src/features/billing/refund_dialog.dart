import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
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
        "${earlierSale ? "Oldingi kungi to'lovni terminal «Bekor qilish» bilan qaytarmaydi. " : ''}"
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
    "Kassadan pul chiqmaydi: summa bron avansiga qaytadi. Keyin uni boshqa schyotga ishlatish, mijozga qaytarish "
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

  /// Javobsiz qolgan qaytarish: aynan o'zi (kalit, tasdiq) qayta yuboriladi, ikki marta qaytarilmaydi.
  final LostRequest _lost = LostRequest();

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
  void dispose() {
    _amount.dispose();
    _reason.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final PosPayment? p = _payment;
    // A reversal is always the whole of what is left of the payment
    final PosMoney? amount = widget.reversal && p != null
        ? _left(p)
        : parseMoney(_amount.text);
    final String reason = _reason.text.trim();
    setState(() {
      _error = p == null
          ? "To'lovni tanlang."
          : (amount == null || !amount.isPositive)
          ? 'Summani kiriting.'
          : amount > _left(p)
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
    final PosScope scope = PosScope.of(context);
    final bool inCash = _inCash && canRefundInCash(p!.tender);
    final bool shortOk = _short != null;
    String? used;
    try {
      final PosRefund refund = await _lost.run<PosRefund>(
        context,
        '${p!.uuid}|${amount!.toApiString()}|$reason|$inCash|$shortOk',
        (String? token, String? key) {
          used = token;
          return scope.data.billing.refund(
            paymentUuid: p.uuid,
            amount: amount,
            reason: reason,
            shiftUuid: scope.session.shift?.uuid,
            inCash: inCash,
            cashShortOk: shortOk,
            approvalToken: token,
            idempotencyKey: key,
          );
        },
        approvalToken: _shortToken,
      );
      if (!mounted) return;
      if (inCash && refund.method != 'cash') {
        // A server of before knows no cash refund of a card payment: it wrote a card refund, so cash must stay
        await _notInCash(refund);
        if (!mounted) return;
      }
      // The whole sale went back before its receipt was registered: no receipt of either will be sent
      final bool neverReceipted =
          refund.fiscal.isWithdrawn ||
          (refund.fiscal.status == 'not_required' &&
              !widget.reversal &&
              widget.bill.awaitingReceipt);
      if (neverReceipted) {
        if ((refund.method ?? p.tender) == 'cash') {
          ReceiptPrinter(scope).openDrawer();
        }
        showPosMessage(
          context,
          'Pul qaytarildi. Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi.',
        );
        Navigator.pop(context, refund);
        return;
      }
      if (refund.fiscal.status == 'not_required') {
        // Wave X: a payment reversed on an unpaid bill: no refund receipt exists or will come. Cash leaves the
        // drawer all the same
        if ((refund.method ?? p.tender) == 'cash') {
          ReceiptPrinter(scope).openDrawer();
        }
        showPosMessage(context, switch (refund.method ?? p.tender) {
          'prepayment' =>
            '${refund.amount.format()} bron avansiga qaytdi: kassadan pul chiqmadi.',
          'account' =>
            'Mijoz qarzi ${refund.amount.format()} ga kamaydi: kassadan pul chiqmadi.',
          'voucher' =>
            '${refund.amount.format()} sertifikatga qaytdi: kassadan pul chiqmadi.',
          'cash' =>
            "${refund.amount.format()} mijozga qaytarildi (kassadan). Qaytarish cheki chiqmaydi: schyot "
                "to'lanmagan edi.",
          _ =>
            "${refund.amount.format()} qaytarildi. Qaytarish cheki chiqmaydi: schyot to'lanmagan edi.",
        });
        Navigator.pop(context, refund);
        return;
      }
      final PosFiscalReceiptDetail? detail = await receiptOf(
        scope.data,
        refund.fiscal,
      );
      if (!mounted) return;
      final ReceiptPrinter printer = ReceiptPrinter(scope);
      final FiscalReceipt doc = refundReceiptOf(
        refund: refund,
        detail: detail,
        order: widget.order,
        header: printer.header,
        now: scope.services.now(),
        cashier: printer.cashier,
      );
      await printer.print(
        context,
        (PaperWidth paper) => layoutFiscalReceipt(doc, paper),
        openDrawer: refund.method == 'cash',
      );
      if (!mounted) return;
      showPosMessage(context, switch (refund.method ?? p.tender) {
        'prepayment' when widget.bill.isBanquet =>
          '${refund.amount.format()} tadbir zakladiga qaytdi. Mijozga «Tadbirlar» → tadbir → «Yakuniy hisob» sahifasida bering.',
        'prepayment' =>
          '${refund.amount.format()} bron avansiga qaytdi: kassadan pul chiqmadi.',
        'account' =>
          'Mijoz qarzi ${refund.amount.format()} ga kamaydi: kassadan pul chiqmadi.',
        // P6-43: back to the certificate, never cash
        'voucher' =>
          '${refund.amount.format()} sertifikatga qaytdi: kassadan pul chiqmadi.',
        _ when refund.fiscal.waitsForSale => "Pul qaytarildi. Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi.",
        _ => '${refund.amount.format()} qaytarildi.',
      });
      Navigator.pop(context, refund);
    } on PosNetworkException {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = "Aloqa yo'q: qaytarish holati noma'lum. Qayta yuborish xavfsiz — ikki marta qaytarilmaydi.";
        });
      }
    } on PosApprovalCancelled {
      if (mounted) setState(() => _busy = false);
    } on Object catch (e) {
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
                    : _earlierSale
                    ? "Bu schyot oldingi smenada to'langan. Pul bugungi ochiq smenadan qaytariladi; yopilgan smena va "
                          "uning Z hisoboti o'zgarmaydi. Qaytarish cheki asl sotuv chekiga bog'lanadi."
                    : "Naqd, karta, QR, bron avansi yoki nasiya to'lovi qaytariladi. Qaytarish cheki asl sotuv "
                          "chekiga bog'lanadi.",
                key: const ValueKey<String>('refund-intro'),
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 12),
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
  'prepayment' => 'Bron avansi',
  'account' => 'Nasiya',
  _ => tenderLabel(tender),
};
