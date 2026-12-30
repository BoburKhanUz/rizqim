import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../menu_day/write_off_dialog.dart';
import '../../shell/approval_dialog.dart';
import '../../shell/destinations.dart';
import '../../shell/pos_scope.dart';
import '../../counter/counter_format.dart';
import '../../terminal/bank_total_section.dart';
import '../billing/cashier_ui.dart';
import '../billing/receipts.dart';
import '../courier_cash/courier_shift_block.dart';
import 'shift_report_mapping.dart';

/// Smenani yopish (Z, POS_SPEC 2.3): naqd kupyura bo'yicha sanaladi, kutilgan summa bilan solishtiriladi va farq
/// ko'rsatiladi. Ochiq buyurtmalar yoki fiskal kutayotgan cheklar bo'lsa server rad etadi — sabab ko'rsatiladi,
/// menejer majburan yopishi mumkin (sabab bilan). Yopilgach Z-hisobot chop etiladi.
class ZClosePage extends StatefulWidget {
  const ZClosePage({super.key, required this.shift, required this.report});

  final PosShift shift;
  final PosShiftReport report;

  @override
  State<ZClosePage> createState() => _ZClosePageState();
}

class _ZClosePageState extends State<ZClosePage> {
  final Map<int, TextEditingController> _counts = <int, TextEditingController>{
    for (final int d in uzsDenominations) d: TextEditingController(),
  };
  bool _busy = false;
  PosConflict? _refusal;

  /// P6-16: bank terminalining kunlik jami (ixtiyoriy; smena yopilishiga hech qachon to'sqinlik qilmaydi).
  final BankTotalController _bank = BankTotalController();

  /// K2-P: the couriers' block; the close and the Z print take what has come and never wait.
  final CourierShiftBlockController _couriers = CourierShiftBlockController();

  @override
  void dispose() {
    _bank.dispose();
    _couriers.dispose();
    for (final TextEditingController t in _counts.values) {
      t.dispose();
    }
    super.dispose();
  }

  Map<int, int> get _breakdown => <int, int>{
    for (final MapEntry<int, TextEditingController> e in _counts.entries)
      if ((int.tryParse(e.value.text) ?? 0) > 0) e.key: int.parse(e.value.text),
  };

  PosMoney get _counted => PosMoney.som(
    _breakdown.entries.fold(
      0,
      (int s, MapEntry<int, int> e) => s + e.key * e.value,
    ),
  );

  PosMoney get _expected => ShiftReportView(widget.report).expectedCash;

  void _bump(int nominal, int delta) {
    final TextEditingController t = _counts[nominal]!;
    final int next = ((int.tryParse(t.text) ?? 0) + delta).clamp(0, 99999);
    setState(() => t.text = next == 0 ? '' : '$next');
  }

  Future<void> _close({bool force = false}) async {
    String? reason;
    if (force) {
      reason = await askReason(
        context,
        title: 'Smenani majburan yopish',
        message:
            "Ochiq buyurtmalar keyingi smenaga o'tadi. Menejer tasdiqlaydi.",
        presets: const <String>[
          'Xona ertaga yopiladi',
          'Chek keyin chiqadi',
          'Kassir almashdi',
        ],
        confirmLabel: 'Majburan yopish',
        confirmVariant: RzButtonVariant.danger,
      );
      if (reason == null || !mounted) return;
    }
    setState(() => _busy = true);
    final PosScope scope = PosScope.of(context);
    final Map<int, int> breakdown = _breakdown;
    final PosMoney counted = _counted;
    try {
      final PosShift closed = await withApproval<PosShift>(
        context,
        (String? token) => scope.data.shifts.close(
          widget.shift.uuid,
          countedBreakdown: breakdown,
          force: force,
          reason: reason,
          approvalToken: token,
          bankTerminal: _bank.input,
        ),
      );
      scope.session.updateShift(null);
      if (!mounted) return;
      final PosShiftReport report = closed.summary ?? widget.report;
      final ReceiptPrinter printer = ReceiptPrinter(scope);
      final ShiftReport doc = ShiftReportView(report).toDocument(
        kind: ShiftReportKind.z,
        header: printer.header,
        shift: closed,
        printedAt: scope.services.now(),
        counted: closed.countedCash ?? counted,
        denominations: closed.countedBreakdown ?? breakdown,
        courierLines: courierShiftLines(_couriers.value),
      );
      await printer.print(
        context,
        (PaperWidth paper) => layoutShiftReport(doc, paper),
      );
      if (mounted) Navigator.pop(context, closed);
    } on PosConflict catch (e) {
      if (!mounted) return;
      if (e.reason == 'shift_has_open_orders' ||
          e.reason == 'shift_has_pending_receipts') {
        setState(() => _refusal = e);
      } else {
        showPosError(context, e);
      }
    } on Object catch (e) {
      if (mounted) showPosError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Scaffold(
      backgroundColor: c.page,
      appBar: AppBar(title: const Text('Smenani yopish (Z)')),
      body: LayoutBuilder(
        builder: (BuildContext context, BoxConstraints box) {
          final Widget count = _countCard(c);
          final Widget result = _resultCard(c);
          if (box.maxWidth < 900) {
            return ListView(
              padding: const EdgeInsets.all(16),
              children: <Widget>[result, const SizedBox(height: 16), count],
            );
          }
          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                flex: 6,
                child: ListView(
                  padding: const EdgeInsets.all(16),
                  children: <Widget>[count],
                ),
              ),
              Expanded(
                flex: 5,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(0, 16, 16, 16),
                  children: <Widget>[result],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _countCard(RzColors c) => PosCard(
    title: 'Kassadagi naqdni sanang',
    child: LayoutBuilder(
      // A phone has no room for the sum at the end of the row: it stands under the note
      builder: (BuildContext context, BoxConstraints box) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          for (final int d in uzsDenominations)
            _countRow(c, d, narrow: box.maxWidth < 400),
        ],
      ),
    ),
  );

  Widget _countRow(RzColors c, int d, {required bool narrow}) {
    final Widget note = Text(
      groupDigits(d, ' '),
      style: RzType.headline.copyWith(color: c.fg, fontWeight: FontWeight.w700),
    );
    final Widget sum = Text(
      PosMoney.som(d * (int.tryParse(_counts[d]!.text) ?? 0)).formatAmount(),
      style: RzType.body.copyWith(color: c.fgMuted),
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: <Widget>[
          if (narrow)
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[note, sum],
              ),
            )
          else
            SizedBox(width: 110, child: note),
          IconButton.filledTonal(
            tooltip: 'Kamaytirish',
            onPressed: () => _bump(d, -1),
            icon: const Icon(Icons.remove_rounded),
          ),
          SizedBox(
            width: 84,
            child: TextField(
              key: ValueKey<String>('denom-$d'),
              controller: _counts[d],
              textAlign: TextAlign.center,
              keyboardType: TextInputType.number,
              inputFormatters: <TextInputFormatter>[
                FilteringTextInputFormatter.digitsOnly,
              ],
              decoration: const InputDecoration(hintText: '0', isDense: true),
              onChanged: (_) => setState(() {}),
            ),
          ),
          IconButton.filledTonal(
            tooltip: "Qo'shish",
            onPressed: () => _bump(d, 1),
            icon: const Icon(Icons.add_rounded),
          ),
          if (!narrow) ...<Widget>[const Spacer(), sum],
        ],
      ),
    );
  }

  Widget _resultCard(RzColors c) {
    final PosMoney counted = _counted;
    final PosMoney diff = counted - _expected;
    final (String label, StatusTone tone) = diff.isZero
        ? ('Farq yo\'q', StatusTone.success)
        : diff.isNegative
        ? ('Kamomad', StatusTone.danger)
        : ('Ortiqcha', StatusTone.warning);
    final PosConflict? refusal = _refusal;
    final Map<String, Object?> data =
        refusal?.data ?? const <String, Object?>{};
    final int openOrders = (data['open_orders'] as List<Object?>?)?.length ?? 0;
    final int pending = (data['pending_bills'] as List<Object?>?)?.length ?? 0;
    final PosSession session = PosScope.of(context).session;
    // A paid order that waits for its receipt is open too: it is in "Navbat", and so are the others
    final bool toFloor = openOrders > 0 && pending == 0 && session.showsFloor;
    final PosTerminalFlow? bankFlow = bankTotalFlowOf(context);
    final bool canForce =
        session.can(PosPermissions.ordersCancel) ||
        session.needsApproval(PosPermissions.ordersCancel);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        PosCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              AmountRow(label: "Kassada bo'lishi kerak", amount: _expected),
              AmountRow(
                label: 'Sanalgan',
                amount: counted,
                bold: true,
                large: true,
              ),
              const Divider(height: 24),
              Row(
                children: <Widget>[
                  TonePill(label: label, tone: tone),
                  const SizedBox(width: 8),
                  // P6-12: fits a phone (the phone mode closes the shift here too)
                  Expanded(
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: Alignment.centerRight,
                      child: Text(
                        diff.isNegative
                            ? '−${diff.abs().format()}'
                            : diff.format(),
                        key: const ValueKey<String>('z-difference'),
                        style: RzType.display.copyWith(
                          color: toneColors(c, tone).$2,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
              // Wave X: a QR refund the provider has not answered yet is told before the Z. A warning only: the
              // shift closes all the same
              if (widget.report.pendingQrRefunds.count > 0) ...<Widget>[
                const SizedBox(height: 16),
                NoticeBanner(
                  key: const ValueKey<String>('z-pending-qr'),
                  message:
                      "QR qaytarish kutilmoqda: ${widget.report.pendingQrRefunds.count} ta, "
                      "${widget.report.pendingQrRefunds.amount.format()}. Provayder hali javob bermadi. Smenani "
                      "yopish mumkin: tasdiqlangach qaytarish keyingi smena hisobotida ko'rinadi.",
                  tone: StatusTone.warning,
                ),
              ],
              const SizedBox(height: 16),
              RzButton(
                key: const ValueKey<String>('z-close'),
                label: 'Smenani yopish (Z)',
                icon: Icons.lock_clock_outlined,
                size: RzButtonSize.lg,
                fullWidth: true,
                onPressed: _busy ? null : () => _close(),
              ),
            ],
          ),
        ),
        CourierShiftBlock(controller: _couriers, shiftUuid: widget.shift.uuid),
        if (widget.report.batchWriteoffs.items.isNotEmpty) ...<Widget>[
          const SizedBox(height: 16),
          PosCard(
            title: 'Hisobdan chiqarilgan taomlar',
            child: ShiftWriteOffsList(writeOffs: widget.report.batchWriteoffs),
          ),
        ],
        if (bankFlow != null) ...<Widget>[
          const SizedBox(height: 16),
          BankTotalSection(
            flow: bankFlow,
            shiftUuid: widget.shift.uuid,
            controller: _bank,
          ),
        ],
        if (refusal != null) ...<Widget>[
          const SizedBox(height: 16),
          PosCard(
            title: 'Smena yopilmadi',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                NoticeBanner(message: refusal.message, tone: StatusTone.danger),
                const SizedBox(height: 8),
                if (openOrders > 0)
                  Text(
                    "Ochiq buyurtmalar: $openOrders ta",
                    style: RzType.body.copyWith(color: c.fg),
                  ),
                if (pending > 0)
                  Text(
                    'Fiskal kutayotgan cheklar: $pending ta',
                    style: RzType.body.copyWith(color: c.fg),
                  ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: <Widget>[
                    RzButton(
                      label: toFloor ? 'Zalga qaytish' : "Navbatda ko'rish",
                      variant: RzButtonVariant.secondary,
                      onPressed: () {
                        final PosScope scope = PosScope.of(context);
                        Navigator.of(context)
                            .popUntil((Route<Object?> r) => r.isFirst);
                        scope.go(
                          toFloor
                              ? CashierDestination.floor
                              : CashierDestination.queue,
                        );
                      },
                    ),
                    if (canForce)
                      RzButton(
                        key: const ValueKey<String>('z-force'),
                        label: 'Majburan yopish',
                        icon: Icons.warning_amber_rounded,
                        variant: RzButtonVariant.danger,
                        onPressed: _busy ? null : () => _close(force: true),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}
