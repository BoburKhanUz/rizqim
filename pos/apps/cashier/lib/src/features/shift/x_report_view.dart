import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../menu_day/write_off_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import '../billing/receipts.dart';
import '../courier_cash/courier_shift_block.dart';
import 'shift_report_mapping.dart';

/// X (yoki Z) hisobotning to'liq ko'rinishi: savdo, to'lov turlari (avans va nasiya alohida — ular bugungi pul emas),
/// karta turlari, kanallar, ofitsiantlar, chegirma, o'chirish, qaytarish, avans, nasiya, kassa va kutilgan naqd.
class ShiftReportBody extends StatelessWidget {
  const ShiftReportBody({super.key, required this.view});

  final ShiftReportView view;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final ShiftReportView v = view;
    Widget title(String t) => Padding(
      padding: const EdgeInsets.only(top: 14, bottom: 4),
      child: Text(t, style: RzType.headline.copyWith(color: c.fg)),
    );
    final List<({String tender, int count, PosMoney amount})> money =
        <({String tender, int count, PosMoney amount})>[
          for (final ({String tender, int count, PosMoney amount}) t
              in v.byTender)
            if (PosTender.fromWire(t.tender)?.isMoneyReceived ?? true) t,
        ];
    final List<({String tender, int count, PosMoney amount})> notMoney =
        <({String tender, int count, PosMoney amount})>[
          for (final ({String tender, int count, PosMoney amount}) t
              in v.byTender)
            if (!(PosTender.fromWire(t.tender)?.isMoneyReceived ?? true)) t,
        ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        title('Savdo'),
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 3),
          child: Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  'Cheklar soni',
                  style: RzType.body.copyWith(color: c.fg),
                ),
              ),
              Text('${v.bills}', style: RzType.body.copyWith(color: c.fg)),
            ],
          ),
        ),
        AmountRow(label: 'Sotuv (cheklar jami)', amount: v.billsTotal),
        AmountRow(label: "Olingan to'lovlar", amount: v.received),
        // Review L: of the money taken, what online pickup orders paid at this till
        for (final ReportAmount t in v.onlineOrderLines)
          AmountRow(
            key: ValueKey<String>('x-online-${t.label.trim()}'),
            label: t.count == null ? t.label : '${t.label} (${t.count})',
            amount: t.amount,
            muted: true,
          ),
        if (v.refunded.isPositive)
          AmountRow(label: 'Qaytarilgan', amount: v.refunded, negative: true),
        AmountRow(label: 'Sof tushum', amount: v.net, bold: true),
        if (v.averageBill.isPositive)
          AmountRow(label: "O'rtacha chek", amount: v.averageBill, muted: true),
        if (v.roomFee.isPositive)
          AmountRow(label: 'Xona puli', amount: v.roomFee, muted: true),
        if (v.serviceCharge.isPositive)
          AmountRow(label: 'Xizmat haqi', amount: v.serviceCharge, muted: true),
        // P6-34: the packaging lines sold (their own receipt lines)
        if (v.packaging.isPositive)
          AmountRow(label: 'Qadoq', amount: v.packaging, muted: true),
        if (v.discount.isPositive)
          AmountRow(label: 'Chegirma', amount: v.discount, muted: true),
        if (v.voidsCount > 0)
          AmountRow(
            label: "O'chirilgan taomlar (${v.voidsCount})",
            amount: v.voidsAmount,
            muted: true,
          ),
        title("To'lov turlari"),
        for (final ({String tender, int count, PosMoney amount}) t in money)
          AmountRow(
            label: '${tenderLabel(t.tender)} (${t.count})',
            amount: t.amount,
          ),
        for (final ({String type, PosMoney amount}) card in v.cards)
          AmountRow(
            label: '   ${cardTypes[card.type] ?? card.type}',
            amount: card.amount,
            muted: true,
          ),
        if (notMoney.isNotEmpty) ...<Widget>[
          title("Pul emas (bugun kassaga tushmagan)"),
          for (final ({String tender, int count, PosMoney amount}) t
              in notMoney)
            AmountRow(
              label: '${tenderLabel(t.tender)} (${t.count})',
              amount: t.amount,
              muted: true,
            ),
        ],
        // P6-41: the QR tender by provider (no commission)
        if (v.qrProviderLines.isNotEmpty) ...<Widget>[
          title("QR to'lovlar"),
          for (final ReportAmount t in v.qrProviderLines)
            AmountRow(
              label: '${t.label} (${t.count})',
              amount: t.amount,
              muted: true,
            ),
        ],
        // P6-43: a certificate sold is an advance (not a sale); redeemed is the prepaid part of the receipts
        if (v.voucherLines.isNotEmpty) ...<Widget>[
          title('Sertifikatlar'),
          for (final ReportAmount t in v.voucherLines)
            AmountRow(
              label: t.count == null ? t.label : '${t.label} (${t.count})',
              amount: t.amount,
              muted: t.label.startsWith('  '),
            ),
        ],
        // P6-53: banquet schedule payments are advances (not sales); refunds of cancelled events
        if (v.banquetLines.isNotEmpty) ...<Widget>[
          title('Tadbirlar'),
          for (final ReportAmount t in v.banquetLines)
            AmountRow(
              label: t.count == null ? t.label : '${t.label} (${t.count})',
              amount: t.amount,
              muted: t.label.startsWith('  '),
            ),
        ],
        // S6: payments a staff member took after going on without a PIN during an outage (owner answer: marked in reports)
        if (v.continued.count > 0) ...<Widget>[
          title("PIN'siz davom etilgan"),
          AmountRow(
            key: const ValueKey<String>('x-continued'),
            label: "To'lovlar (${v.continued.count})",
            amount: v.continued.amount,
          ),
        ],
        // Wave X: apart from the sales and the drawer (shown only when the server sends them and there are some)
        if (v.auditLines.isNotEmpty || v.receiptLines.isNotEmpty) ...<Widget>[
          title('Alohida qaydlar'),
          for (final String line in v.receiptLines)
            Padding(
              key: ValueKey<String>('x-receipts-${line.split(':').first}'),
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Text(line, style: RzType.body.copyWith(color: c.fg)),
            ),
          for (final ReportAmount t in v.auditLines)
            AmountRow(
              key: ValueKey<String>('x-audit-${t.label.trim()}'),
              label: t.count == null ? t.label : '${t.label} (${t.count})',
              amount: t.amount,
              muted: t.label.startsWith('  '),
            ),
          for (final String note in v.auditNotes)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                note,
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
        ],
        title('Zaklad va nasiya'),
        AmountRow(label: 'Olingan zakladlar', amount: v.depositsTaken),
        AmountRow(label: 'Sotuvda ayirilgan zaklad', amount: v.depositsApplied),
        if (v.depositsRefunded.isPositive)
          AmountRow(label: 'Qaytarilgan zaklad', amount: v.depositsRefunded),
        AmountRow(label: 'Nasiyaga sotuv', amount: v.creditSales),
        AmountRow(label: "Qarz to'lovlari", amount: v.creditRepayments),
        if (v.byChannel.isNotEmpty) ...<Widget>[
          title('Qayerdan kelgan'),
          for (final ({String channel, int orders, PosMoney amount}) ch
              in v.byChannel)
            AmountRow(
              label: '${channelLabel(ch.channel)} (${ch.orders})',
              amount: ch.amount,
            ),
        ],
        if (v.byWaiter.isNotEmpty) ...<Widget>[
          title('Ofitsiantlar'),
          for (final ({String name, PosMoney amount, PosMoney service}) w
              in v.byWaiter)
            AmountRow(
              label: w.name,
              amount: w.amount,
              trailing: 'xizmat ${w.service.formatAmount()}',
            ),
        ],
        // P6-22: tips are not revenue — their own section, never in the sales above
        if (v.tipLines.isNotEmpty) ...<Widget>[
          title('Choy puli (tushum emas)'),
          for (final ReportAmount t in v.tipLines)
            AmountRow(
              label: t.count == null ? t.label : '${t.label} (${t.count})',
              amount: t.amount,
              bold: t.label == 'Jami',
              muted: t.label.startsWith('  '),
            ),
        ],
        if (v.report.batchWriteoffs.items.isNotEmpty) ...<Widget>[
          title('Hisobdan chiqarilgan taomlar'),
          ShiftWriteOffsList(writeOffs: v.report.batchWriteoffs),
        ],
        title('Kassa (naqd)'),
        DrawerLedger(view: v, keyPrefix: 'x'),
      ],
    );
  }
}

/// Wave L (finding 6): the drawer line by line, on the X and on the shift page: a person with a pencil adds the lines
/// up to the cash the drawer should hold.
class DrawerLedger extends StatelessWidget {
  const DrawerLedger({super.key, required this.view, required this.keyPrefix});

  final ShiftReportView view;

  /// The rows' keys start with it: `x` (the X), `shift` (the shift page under it).
  final String keyPrefix;

  static const Map<String, String> _keys = <String, String>{
    'Choy puli (naqd)': 'cash-tips',
    'Sertifikat sotuvi (naqd)': 'cash-vouchers',
    'Tadbir zakladi (naqd)': 'cash-banquets',
    'Tadbir qaytarish (naqd)': 'cash-banquet-refunds',
    'Choy puli berildi': 'tip-payouts',
  };

  ValueKey<String> _key(String label) =>
      ValueKey<String>('$keyPrefix-${_keys[label] ?? label}');

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: <Widget>[
      AmountRow(label: "Boshlang'ich", amount: view.openingCash),
      for (final ReportAmount a in view.drawerIn)
        AmountRow(key: _key(a.label), label: a.label, amount: a.amount),
      for (final ReportAmount a in view.drawerOut)
        AmountRow(
          key: _key(a.label),
          label: a.label,
          amount: a.amount,
          negative: true,
        ),
      const Divider(height: 20),
      AmountRow(
        label: keyPrefix == 'x' ? 'Kassada bo\'lishi kerak' : 'Kutilgan naqd',
        amount: view.expectedCash,
        bold: true,
        large: true,
      ),
    ],
  );
}

/// X hisobot oynasi: ko'rish va chop etish.
Future<void> showXReport(
  BuildContext context,
  PosShift shift,
  PosShiftReport report,
) async {
  // K2-P: the couriers' block comes (or does not) while the report is already on the screen
  final CourierShiftBlockController couriers = CourierShiftBlockController();
  await _showXReport(context, shift, report, couriers);
  couriers.dispose();
}

Future<void> _showXReport(
  BuildContext context,
  PosShift shift,
  PosShiftReport report,
  CourierShiftBlockController couriers,
) => showScopedDialog<void>(context, (BuildContext context) {
  final ShiftReportView view = ShiftReportView(report);
  final PosScope scope = PosScope.of(context);
  return AlertDialog(
    title: Text(
      'X-hisobot · ${report.generatedAt == null ? '' : '${dm(report.generatedAt!)} ${hm(report.generatedAt!)}'}',
    ),
    content: SizedBox(
      width: 520,
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            ShiftReportBody(view: view),
            CourierShiftBlock(controller: couriers, shiftUuid: shift.uuid),
          ],
        ),
      ),
    ),
    actions: <Widget>[
      RzButton(
        label: 'Yopish',
        variant: RzButtonVariant.ghost,
        onPressed: () => Navigator.pop(context),
      ),
      RzButton(
        label: 'Chop etish',
        icon: Icons.print_outlined,
        onPressed: () async {
          final ReceiptPrinter printer = ReceiptPrinter(scope);
          final ShiftReport doc = view.toDocument(
            kind: ShiftReportKind.x,
            header: printer.header,
            shift: shift,
            printedAt: scope.services.now(),
            courierLines: courierShiftLines(couriers.value),
          );
          final bool ok = await printer.print(
            context,
            (PaperWidth paper) => layoutShiftReport(doc, paper),
          );
          if (ok && context.mounted) {
            showPosMessage(context, 'X-hisobot chop etildi.');
          }
        },
      ),
    ],
  );
});

/// Hisobot karta: katta raqam va yorliq.
class StatTile extends StatelessWidget {
  const StatTile({
    super.key,
    required this.label,
    required this.value,
    this.tone,
  });

  final String label;
  final String value;
  final StatusTone? tone;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return ConstrainedBox(
      constraints: const BoxConstraints(minWidth: 180),
      child: PosCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Text(label, style: RzType.footnote.copyWith(color: c.fgMuted)),
            const SizedBox(height: 4),
            Text(
              value,
              style: RzType.title.copyWith(
                color: tone == null ? c.fg : toneColors(c, tone!).$2,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// [StatTile]s side by side in equal columns, as many as fit (one under another on a phone).
class StatRow extends StatelessWidget {
  const StatRow({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) {
      const double gap = 12;
      final int n = ((box.maxWidth + gap) ~/ (220 + gap)).clamp(
        1,
        children.length,
      );
      return Wrap(
        spacing: gap,
        runSpacing: gap,
        children: <Widget>[
          for (final Widget w in children)
            SizedBox(width: (box.maxWidth - gap * (n - 1)) / n, child: w),
        ],
      );
    },
  );
}
