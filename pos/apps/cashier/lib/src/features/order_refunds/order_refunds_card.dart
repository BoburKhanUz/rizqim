import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import '../billing/cashier_ui.dart';
import '../billing/receipts.dart';

/// L wave: "Mijozga qaytariladigan pul" on the shift page: marketplace orders paid in cash whose refund RIZQIM approved.
/// The money leaves the open shift's drawer here and nowhere else. Review LR, E1: also online pickups paid at a till and
/// cancelled since: such a row only opens the order's bill, where the money is given back. Nothing to give back, or a server that does not know
/// this yet: no card.
class OrderRefundsCard extends StatefulWidget {
  const OrderRefundsCard({
    super.key,
    required this.refunds,
    required this.shiftUuid,
    required this.reason,
    required this.onChanged,
  });

  final List<PosOrderRefund> refunds;
  final String shiftUuid;

  /// Why nothing can be given now (offline, no permission); `null`: it can.
  final String? reason;

  /// The drawer or the list changed.
  final VoidCallback onChanged;

  @override
  State<OrderRefundsCard> createState() => _OrderRefundsCardState();
}

class _OrderRefundsCardState extends State<OrderRefundsCard> {
  /// An unanswered request goes again as it was (key, approval).
  final LostRequest _lost = LostRequest();
  bool _busy = false;
  String? _message;

  Future<void> _pay(PosOrderRefund r) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _message = null;
    });
    final PosScope scope = PosScope.of(context);
    try {
      final bool sure = await confirmAction(
        context,
        title: 'Mijozga pul qaytarish',
        message:
            '#${r.code}: kassadan ${r.amount.format()} mijozga beriladi. Davom etamizmi?',
        confirmLabel: 'Ha, berdim',
      );
      if (!sure || !mounted) return;
      await _lost.run<void>(
        context,
        '${r.orderUuid}:${r.amount.toApiString()}:${widget.shiftUuid}',
        (String? token, String? key) => scope.data.orderRefunds.pay(
          r,
          shiftUuid: widget.shiftUuid,
          idempotencyKey: key,
          approvalToken: token,
        ),
      );
      ReceiptPrinter(scope).openDrawer();
      if (mounted) {
        showPosMessage(context, '#${r.code}: ${r.amount.format()} qaytarildi.');
      }
      widget.onChanged();
    } on PosApprovalCancelled {
      // The manager's window was closed: nothing was written
    } on PosException catch (e) {
      final PosMoney? cash = PosMoney.tryParse(e.data['expected_cash']);
      if (mounted) {
        setState(
          () => _message = e.isNetworkError
              ? "Javob kelmadi. Shu tugmani yana bosing: pul ikki marta yozilmaydi."
              : cash != null
              ? '${e.message} Kassada ${cash.format()} bor.'
              : e.message,
        );
      }
      widget.onChanged();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _openBill(PosOrderRefund r) async {
    await CashierRoutes.openBilling<void>(context, orderUuid: r.orderUuid);
    widget.onChanged();
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final String? message = _message;
    if (widget.refunds.isEmpty && message == null) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: PosCard(
        title: 'Mijozga qaytariladigan pul',
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            if (widget.refunds.any((PosOrderRefund r) => !r.onBill))
              Text(
                "RIZQIM qaytarishni tasdiqlagan. Pulni mijozga shu yerdan bering, chiqim qilib yozmang.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
            if (widget.refunds.any((PosOrderRefund r) => r.onBill))
              Text(
                "Bekor qilingan buyurtmaning kassada olingan puli schyotidan qaytariladi: «Pulni qaytarish»ni bosing.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
            for (final PosOrderRefund r in widget.refunds) ...<Widget>[
              const SizedBox(height: 12),
              Row(
                children: <Widget>[
                  Expanded(
                    child: Text(
                      <String>[
                        '#${r.code}',
                        if (r.customerName != null) r.customerName!,
                        r.amount.format(),
                      ].join(' · '),
                      style: RzType.body.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                  const SizedBox(width: 12),
                  RzButton(
                    key: ValueKey<String>('order-refund-${r.orderUuid}'),
                    label: r.onBill ? 'Schyotni ochish' : 'Pulni berish',
                    icon: r.onBill
                        ? Icons.receipt_long_rounded
                        : Icons.north_east_rounded,
                    size: RzButtonSize.lg,
                    variant: RzButtonVariant.secondary,
                    onPressed: widget.reason == null && !_busy
                        ? () => unawaited(r.onBill ? _openBill(r) : _pay(r))
                        : null,
                  ),
                ],
              ),
            ],
            if (message ?? widget.reason case final String text) ...<Widget>[
              const SizedBox(height: 12),
              NoticeBanner(
                key: const ValueKey<String>('order-refund-notice'),
                icon: Icons.info_outline_rounded,
                message: text,
              ),
            ],
          ],
        ),
      ),
    );
  }
}
