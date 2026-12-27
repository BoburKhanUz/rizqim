import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/billing/cashier_ui.dart';
import '../features/billing/receipts.dart';
import 'approval_dialog.dart';
import 'pos_scope.dart';
import 'sync_remainders.dart';

/// One payment of a sync error that is on no bill and still paid: what it is, and what a manager can do with it.
/// "Schyotga qo'yish" needs `orders.cancel` and an order that is still open; "Mijozga qaytarish" needs `pos.refund`.
class UnallocatedPaymentTile extends StatefulWidget {
  const UnallocatedPaymentTile({
    super.key,
    required this.opId,
    required this.payment,
    required this.remainders,
    required this.onChanged,
    this.remainder = false,
  });

  final String opId;
  final PosUnallocatedPayment payment;
  final SyncRemainders remainders;

  /// Something was done: the list is read again.
  final VoidCallback onChanged;

  /// Split off a payment that went onto a bill: only a refund is left for it.
  final bool remainder;

  @override
  State<UnallocatedPaymentTile> createState() => _UnallocatedPaymentTileState();
}

class _UnallocatedPaymentTileState extends State<UnallocatedPaymentTile> {
  bool _busy = false;

  PosUnallocatedPayment get _p => widget.payment;

  LostRequest _lost(String action) {
    final LostRequestMemory memory = PosScope.of(context).services.lostRequests;
    return LostRequest(memory: memory, scope: 'sync.$action:${_p.uuid}');
  }

  Future<void> _attach({String? billUuid}) async {
    final PosScope scope = PosScope.of(context);
    final PosOffline offline = scope.data.offline!;
    setState(() => _busy = true);
    try {
      final PosPaymentAttached r = await _lost('attach')
          .run<PosPaymentAttached>(
            context,
            'attach:${billUuid ?? ''}',
            (String? _, String? key) => offline.attachPayment(
              _p.uuid,
              billUuid: billUuid,
              idempotencyKey: key,
            ),
          );
      if (!mounted) return;
      final PosUnallocatedPayment? rest = r.remainder;
      if (rest != null) widget.remainders.add(widget.opId, rest);
      final String onBill =
          "${r.payment.amount.format()} ${r.bill.number}-schyotga qo'yildi.";
      showPosMessage(
        context,
        rest != null
            ? "$onBill Ortiqcha ${rest.amount.format()} schyotga sig'madi: uni mijozga qaytaring."
            : r.bill.due.isPositive
            ? "$onBill Schyotda yana ${r.bill.due.format()} to'lanishi kerak: kassada oling."
            : "$onBill Schyot to'liq to'landi.",
      );
      widget.onChanged();
    } on PosNetworkException {
      if (mounted) {
        showPosMessage(
          context,
          "Aloqa yo'q: to'lov schyotga qo'yilgani noma'lum. Qayta bosish xavfsiz — ikki marta yozilmaydi.",
        );
      }
    } on PosRejected catch (e) {
      if (!mounted) return;
      if (e.reason == 'bill_required') {
        final List<PosBillChoice> bills = PosBillChoice.of(e.data);
        if (bills.isEmpty) {
          showPosError(context, e);
          return;
        }
        final PosBillChoice? picked = await showDialog<PosBillChoice>(
          context: context,
          builder: (BuildContext _) =>
              _BillPicker(bills: bills, amount: _p.amount),
        );
        if (picked != null && mounted) await _attach(billUuid: picked.uuid);
        return;
      }
      showPosError(context, e);
    } on PosConflict catch (e) {
      if (!mounted) return;
      // order_closed, bill_awaiting_fiscal, payment_refunded: the server's own words; the list is read again so the
      // action that is left shows
      showPosMessage(context, e.message);
      widget.onChanged();
    } on PosApprovalCancelled {
      // nothing happened
    } on Object catch (e) {
      if (mounted) showPosError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _giveBack() async {
    final PosScope scope = PosScope.of(context);
    final PosOffline offline = scope.data.offline!;
    final String? reason = await showDialog<String>(
      context: context,
      builder: (BuildContext _) => _GiveBackDialog(payment: _p),
    );
    if (reason == null || !mounted) return;
    setState(() => _busy = true);
    try {
      final PosPaymentGivenBack r = await _lost('refund')
          .run<PosPaymentGivenBack>(
            context,
            'refund:$reason',
            (String? _, String? key) => offline.refundPayment(
              _p.uuid,
              reason: reason,
              shiftUuid: scope.session.shift?.uuid,
              idempotencyKey: key,
            ),
          );
      if (!mounted) return;
      widget.remainders.settled(_p.uuid);
      if (r.method == 'cash') ReceiptPrinter(scope).openDrawer();
      showPosMessage(
        context,
        r.method == 'cash'
            ? '${r.amount.format()} mijozga qaytarildi: naqd kassadan chiqdi.'
            : "${r.amount.format()} qaytarildi: karta to'lovini bank terminalida bekor qiling.",
      );
      widget.onChanged();
    } on PosNetworkException {
      if (mounted) {
        showPosMessage(
          context,
          "Aloqa yo'q: qaytarish holati noma'lum. Qayta bosish xavfsiz — ikki marta qaytarilmaydi.",
        );
      }
    } on PosConflict catch (e) {
      if (!mounted) return;
      if (e.reason == 'shift_not_open' || e.reason == PosReasons.shiftClosed) {
        // Cash leaves a drawer: a shift has to be open
        showPosMessage(context, e.message);
      } else {
        showPosMessage(context, e.message);
        widget.onChanged();
      }
    } on PosApprovalCancelled {
      // nothing happened
    } on Object catch (e) {
      if (mounted) showPosError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosSession session = PosScope.of(context).session;
    final bool canAttach =
        session.can(PosPermissions.ordersCancel) &&
        !_p.orderClosed &&
        !widget.remainder;
    final bool canRefund = session.can(PosPermissions.refund);
    return Container(
      key: ValueKey<String>('unallocated-${_p.uuid}'),
      margin: const EdgeInsets.only(top: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: c.surface,
        border: Border.all(color: c.line),
        borderRadius: BorderRadius.circular(RzRadius.control),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: <Widget>[
              Text(
                '${tenderLabel(_p.tender)} · ${_p.amount.format()}',
                style: RzType.headline.copyWith(color: c.fg),
              ),
              TonePill(
                label: widget.remainder ? 'Qoldiq' : 'Schyotga tushmagan',
                tone: StatusTone.warning,
              ),
              if (_p.lateSync)
                TonePill(
                  key: ValueKey<String>('late-${_p.uuid}'),
                  label: 'Kechikkan',
                  tone: StatusTone.info,
                  icon: Icons.schedule_rounded,
                ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            <String>[
              if (widget.remainder) "To'lov schyotdan ko'p edi: ortig'i ajratildi. Uni mijozga qaytaring.",
              if (_p.lateSync)
                "Smena yopilgandan keyin serverga yetib kelgan: kassaning keyingi smenasi hisobotida alohida "
                    "qatorda ko'rinadi.",
              if (_p.orderClosed && !widget.remainder)
                "Buyurtma yopilgan yoki bekor qilingan: bu pulni schyotga qo'yib bo'lmaydi, faqat mijozga "
                    'qaytariladi.',
              if (!_p.orderClosed && !widget.remainder && !_p.lateSync) "Pul olingan, lekin hech bir schyotga yozilmagan: schyotga qo'ying yoki mijozga qaytaring.",
            ].join(' '),
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
          if (canAttach || canRefund)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
                children: <Widget>[
                  if (canAttach)
                    RzButton(
                      key: ValueKey<String>('attach-${_p.uuid}'),
                      label: "Schyotga qo'yish",
                      icon: Icons.receipt_long_outlined,
                      variant: RzButtonVariant.secondary,
                      onPressed: _busy ? null : () => unawaited(_attach()),
                    ),
                  if (canRefund)
                    RzButton(
                      key: ValueKey<String>('giveback-${_p.uuid}'),
                      label: 'Mijozga qaytarish',
                      icon: Icons.undo_rounded,
                      variant: RzButtonVariant.ghost,
                      onPressed: _busy ? null : () => unawaited(_giveBack()),
                    ),
                ],
              ),
            )
          else
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                "Buni menejer hal qiladi (schyotga qo'yish yoki mijozga qaytarish).",
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
        ],
      ),
    );
  }
}

/// 422 `bill_required`: the order has several open bills; the manager picks the one the money goes onto.
class _BillPicker extends StatelessWidget {
  const _BillPicker({required this.bills, required this.amount});

  final List<PosBillChoice> bills;
  final PosMoney amount;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return AlertDialog(
      title: const Text("Qaysi schyotga qo'yilsin?"),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Text(
              "Buyurtmada bir nechta ochiq schyot bor. ${amount.format()} qaysi biriga yozilsin?",
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            const SizedBox(height: 8),
            for (final PosBillChoice b in bills)
              ListTile(
                key: ValueKey<String>('pick-bill-${b.number}'),
                leading: const Icon(Icons.receipt_long_outlined),
                title: Text('${b.number}-schyot'),
                trailing: Text(
                  b.total.format(),
                  style: RzType.headline.copyWith(color: c.fg),
                ),
                onTap: () => Navigator.pop(context, b),
              ),
          ],
        ),
      ),
      actions: <Widget>[
        RzButton(
          label: 'Bekor qilish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context),
        ),
      ],
    );
  }
}

/// The reason of giving an unallocated payment back to the guest (required by the server).
class _GiveBackDialog extends StatefulWidget {
  const _GiveBackDialog({required this.payment});

  final PosUnallocatedPayment payment;

  @override
  State<_GiveBackDialog> createState() => _GiveBackDialogState();
}

class _GiveBackDialogState extends State<_GiveBackDialog> {
  final TextEditingController _reason = TextEditingController();
  String? _error;

  static const List<String> _presets = <String>[
    'Buyurtma bekor qilingan',
    "Ortiqcha to'lov",
    "Ikki marta to'langan",
  ];

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  void _submit() {
    final String reason = _reason.text.trim();
    if (reason.isEmpty) {
      setState(() => _error = 'Sababini yozing.');
      return;
    }
    Navigator.pop(context, reason);
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosUnallocatedPayment p = widget.payment;
    return AlertDialog(
      title: const Text('Mijozga qaytarish'),
      content: SizedBox(
        width: 440,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              AmountRow(
                label: '${tenderLabel(p.tender)} (to\'liq)',
                amount: p.amount,
                bold: true,
              ),
              const SizedBox(height: 8),
              Text(
                p.tender == 'cash'
                    ? "Naqd pul ochiq smenaning kassasidan chiqadi. Qaytarish cheki chiqmaydi: bu pulga sotuv cheki "
                          "berilmagan."
                    : "Karta to'lovi bank terminalida bekor qilinadi: kassadan naqd chiqmaydi. Qaytarish cheki "
                          "chiqmaydi: bu pulga sotuv cheki berilmagan.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: <Widget>[
                  for (final String preset in _presets)
                    ChoiceChip(
                      label: Text(preset),
                      selected: _reason.text == preset,
                      materialTapTargetSize: MaterialTapTargetSize.padded,
                      onSelected: (_) => setState(() {
                        _reason.text = preset;
                        _error = null;
                      }),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              TextField(
                key: const ValueKey<String>('giveback-reason'),
                controller: _reason,
                maxLength: 500,
                decoration: const InputDecoration(labelText: 'Sabab'),
                onChanged: (_) => setState(() => _error = null),
              ),
              if (_error != null)
                Text(
                  _error!,
                  style: RzType.body.copyWith(color: c.dangerSoftFg),
                ),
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
          key: const ValueKey<String>('giveback-submit'),
          label: 'Qaytarish',
          variant: RzButtonVariant.danger,
          onPressed: _submit,
        ),
      ],
    );
  }
}
