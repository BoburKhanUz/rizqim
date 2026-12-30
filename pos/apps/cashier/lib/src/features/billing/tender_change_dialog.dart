import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../../terminal/card_reference_fields.dart';
import 'cashier_ui.dart';
import 'refund_dialog.dart' show refundLeft;

/// Kassir qo'lda kiritadigan turlar: faqat shular orasida o'zgartiriladi (server ham shunday tekshiradi).
const List<PosTender> changeableTenders = <PosTender>[
  PosTender.cash,
  PosTender.card,
  PosTender.qr,
];

/// Schyotda turi o'zgartiriladigan to'lovlar: to'langan schyot, [shift] ochilganidan keyin olingan, to'liq
/// qaytarilmagan. Provayder tasdiqlagan QR va boshqa kassaning to'lovini server o'z so'zi bilan rad etadi.
List<PosPayment> tenderChangeable(
  PosBill bill,
  List<PosRefund> refunds,
  PosShiftSummary? shift,
) {
  if (!bill.isPaid || shift == null) return const <PosPayment>[];
  final DateTime? opened = shift.openedAt;
  return <PosPayment>[
    for (final PosPayment p in bill.payments)
      if (changeableTenders.contains(p.tenderKind) &&
          refundLeft(p, refunds).isPositive &&
          (opened == null || p.paidAt == null || !p.paidAt!.isBefore(opened)))
        p,
  ];
}

/// "To'lov turini o'zgartirish" (Review L, LH 3): "Naqd" bosilgan, mijoz esa kartadan to'lagan. Faqat to'lov turi
/// o'zgaradi (buyurtma, ombor va summa emas), to'lovni olgan smena ochiq ekan, `pos.refund` yoki menejer PIN'i va sabab
/// bilan. O'zgargan schyotni qaytaradi (bekor qilinsa `null`).
Future<PosBill?> showTenderChangeDialog(
  BuildContext context, {
  required PosBill bill,
  required List<PosPayment> payments,
}) => showScopedDialog<PosBill>(
  context,
  (BuildContext _) => _TenderChangeDialog(bill: bill, payments: payments),
);

class _TenderChangeDialog extends StatefulWidget {
  const _TenderChangeDialog({required this.bill, required this.payments});

  final PosBill bill;
  final List<PosPayment> payments;

  @override
  State<_TenderChangeDialog> createState() => _TenderChangeDialogState();
}

class _TenderChangeDialogState extends State<_TenderChangeDialog> {
  late PosPayment _payment = widget.payments.first;
  PosTender? _to;
  String? _cardType;
  final TextEditingController _txn = TextEditingController();
  final TextEditingController _last4 = TextEditingController();
  final TextEditingController _reference = TextEditingController();
  final TextEditingController _reason = TextEditingController();
  String? _error;
  bool _busy = false;

  /// Javobsiz qolgan so'rov o'sha kalit va tasdiq bilan qayta ketadi.
  final LostRequest _lost = LostRequest();

  static const List<String> _presets = <String>[
    'Xato tur bosilgan',
    "Mijoz boshqa yo'l bilan to'ladi",
  ];

  @override
  void dispose() {
    _txn.dispose();
    _last4.dispose();
    _reference.dispose();
    _reason.dispose();
    super.dispose();
  }

  String? _check() {
    if (_to == null) return "To'g'ri to'lov turini tanlang.";
    if (_to == PosTender.card) {
      if (_cardType == null) return 'Karta turini tanlang.';
      if (_txn.text.trim().isEmpty) {
        return 'Bank terminali chekidagi tranzaksiya raqamini kiriting.';
      }
      final String? last4 = cardLast4Error(_last4.text);
      if (last4 != null) return last4;
    }
    return _reason.text.trim().length < 3 ? 'Sababini yozing.' : null;
  }

  Future<void> _submit() async {
    setState(() => _error = _check());
    if (_error != null) return;
    setState(() => _busy = true);
    final PosScope scope = PosScope.of(context);
    final PosPayment p = _payment;
    final PosTender to = _to!;
    final bool card = to == PosTender.card;
    final String last4 = _last4.text.trim();
    final String reference = _reference.text.trim();
    final String reason = _reason.text.trim();
    try {
      final PosBill bill = await _lost.run<PosBill>(
        context,
        '${p.uuid}|${p.tender}|${to.wire}|$_cardType|${_txn.text.trim()}|$last4|$reference|$reason',
        (String? token, String? key) => scope.data.billing.changeTender(
          p.uuid,
          from: p.tender,
          to: to,
          reason: reason,
          cardType: card ? _cardType : null,
          transactionId: card ? _txn.text.trim() : null,
          cardLast4: card && last4.isNotEmpty ? last4 : null,
          reference: to == PosTender.qr && reference.isNotEmpty
              ? reference
              : null,
          shiftUuid: scope.session.shift?.uuid,
          approvalToken: token,
          idempotencyKey: key,
        ),
      );
      if (!mounted) return;
      showPosMessage(
        context,
        "To'lov turi o'zgartirildi: ${tenderLabel(p.tender)} → ${tenderLabel(to.wire)}, ${p.amount.format()}.",
      );
      Navigator.pop(context, bill);
    } on PosNetworkException {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = "Aloqa yo'q: natija noma'lum. Qayta yuborish xavfsiz — ikki marta o'zgarmaydi.";
        });
      }
    } on PosApprovalCancelled {
      if (mounted) setState(() => _busy = false);
    } on Object catch (e) {
      if (e is PosConflict &&
          (e.reason == PosReasons.shiftClosed ||
              e.reason == 'tender_change_shift_closed')) {
        unawaited(reloadShift(scope));
      }
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = switch (e) {
          // A server of before has no such request: the old way still works
          PosNotFound() => "Server bu amalni hali bilmaydi yoki to'lov topilmadi. Pulni qaytaring va to'g'ri tur bilan qayta oling.",
          final PosValidationException v => v.firstError,
          final PosException x => x.message,
          _ => null,
        };
      });
      if (e is! PosException) showPosError(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosTerminalFlow? flow = cardFlowOf(context);
    return AlertDialog(
      title: const Text("To'lov turini o'zgartirish"),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                "Faqat to'lov turi o'zgaradi: buyurtma, summa va ombor o'zgarmaydi. Smena hisoboti va kassadagi naqd "
                "yangi tur bilan hisoblanadi.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 12),
              if (widget.payments.length > 1) ...<Widget>[
                Text(
                  "Qaysi to'lov",
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
                const SizedBox(height: 6),
                ChoiceRow<PosPayment>(
                  options: <PosPayment, String>{
                    for (final PosPayment p in widget.payments)
                      p: '${tenderLabel(p.tender)} · ${p.amount.formatAmount()}',
                  },
                  selected: _payment,
                  onSelected: (PosPayment p) => setState(() {
                    _payment = p;
                    if (_to == p.tenderKind) _to = null;
                    _error = null;
                  }),
                ),
              ] else
                AmountRow(
                  label: 'Hozir: ${tenderLabel(_payment.tender)}',
                  amount: _payment.amount,
                  bold: true,
                ),
              const SizedBox(height: 12),
              Text(
                "Aslida qanday to'langan",
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 6),
              ChoiceRow<PosTender>(
                key: const ValueKey<String>('tender-change-to'),
                options: <PosTender, String>{
                  for (final PosTender t in changeableTenders)
                    if (t != _payment.tenderKind)
                      t: t == PosTender.qr ? "QR yoki o'tkazma" : t.label,
                },
                selected: _to,
                onSelected: (PosTender t) => setState(() {
                  _to = t;
                  _error = null;
                }),
              ),
              if (_to == PosTender.card) ...<Widget>[
                const SizedBox(height: 12),
                ChoiceRow<String>(
                  options: cardTypes,
                  selected: _cardType,
                  onSelected: (String t) => setState(() => _cardType = t),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const ValueKey<String>('tender-txn'),
                  controller: _txn,
                  decoration: InputDecoration(
                    labelText: cardReferenceLabel(flow),
                  ),
                ),
                if (flow?.asksCardReference ?? false) ...<Widget>[
                  const SizedBox(height: 12),
                  CardLast4Field(
                    controller: _last4,
                    onChanged: (_) => setState(() {}),
                  ),
                ],
              ],
              if (_to == PosTender.qr) ...<Widget>[
                const SizedBox(height: 12),
                TextField(
                  controller: _reference,
                  decoration: const InputDecoration(
                    labelText: "To'lov raqami (ixtiyoriy)",
                  ),
                ),
              ],
              if (_to != null) ...<Widget>[
                const SizedBox(height: 12),
                NoticeBanner(
                  key: const ValueKey<String>('tender-change-effect'),
                  message: switch (_to) {
                    PosTender.cash =>
                      "Kassada ${_payment.amount.format()} naqd bo'lishi kerak: pul qutida ekanini tekshiring.",
                    PosTender.card => "Bank terminali chekida shu summa borligini tekshiring: bank terminalida yangi amal qilinmaydi.",
                    _ => "Pul hisobingizga tushganini tekshiring: yangi QR so'ralmaydi.",
                  },
                  icon: Icons.info_outline_rounded,
                  tone: StatusTone.info,
                ),
                const SizedBox(height: 8),
                Text(
                  "Fiskal chek avvalgi tur bilan yuborilgan va o'zgarmaydi: u hisobchi uchun belgilab qo'yiladi.",
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ],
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
                key: const ValueKey<String>('tender-change-reason'),
                controller: _reason,
                decoration: const InputDecoration(labelText: 'Sabab'),
                onChanged: (_) => setState(() {}),
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  key: const ValueKey<String>('tender-change-error'),
                  style: RzType.body.copyWith(color: c.dangerSoftFg),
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
          key: const ValueKey<String>('tender-change-save'),
          label: "O'zgartirish",
          onPressed: _busy ? null : _submit,
        ),
      ],
    );
  }
}
