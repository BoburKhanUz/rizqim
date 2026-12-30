import '../documents/pre_check.dart';
import '../format.dart';
import '../print/print_line.dart';
import '../print/print_writer.dart';
import 'receipt_layout.dart';

/// Schyot → qatorlar. Pastida doim "Bu fiskal chek emas"; qayta chop etilsa "NUSXA".
PrintLayout layoutPreCheck(PreCheck c, PaperWidth paper) {
  final PrintWriter w = PrintWriter(paper);
  writeHeader(w, c.header);
  w.divider('=');
  w.center(
    c.billLabel == null ? 'SCHYOT' : 'SCHYOT (${c.billLabel})',
    bold: true,
    size: PrintTextSize.tall,
  );
  if (c.isCopy) writeCopyMark(w);
  if (c.tableLabel != null || c.guests != null) {
    w.spread(
      c.tableLabel ?? '',
      c.guests == null ? '' : 'Mehmonlar: ${c.guests}',
    );
  }
  if (c.waiter != null) w.text('Ofitsiant: ${c.waiter}');
  if (c.orderCode != null) w.text('Buyurtma: ${c.orderCode}');
  w.spread(
    c.openedAt == null ? '' : 'Ochildi: ${formatReceiptTime(c.openedAt!)}',
    formatReceiptDateTime(c.printedAt),
  );
  w.divider();

  for (final PreCheckItem item in c.items) {
    w.text(item.name);
    // P6-31: a combo's parts, without prices
    for (final String part in item.parts) {
      w.text(paperPart(part), indent: 2);
    }
    for (final String m in item.modifiers) {
      w.text('+ $m', indent: 2);
    }
    w.pair(
      item.quantity.priced(item.unitPrice),
      paperAmount(item.amount),
      indent: 2,
    );
  }
  w.divider();
  w.pair('Taomlar:', paperAmount(c.itemsTotal));
  for (final BillCharge charge in c.charges) {
    w.pair('${charge.title}:', paperAmount(charge.amount));
    if (charge.note != null) w.text(charge.note!, indent: 2);
  }
  w.divider('=');
  w.pair('JAMI:', paperAmount(c.total), bold: true, size: PrintTextSize.tall);
  if (!c.prepaid.isZero) {
    w.pair('Zaklad:', '-${paperAmount(c.prepaid)}');
    w.pair(
      "TO'LASH KERAK:",
      paperAmount(c.toPay),
      bold: true,
      size: PrintTextSize.tall,
    );
  }
  if (c.perPerson != null) {
    w.pair(
      'Kishi boshiga (${c.shares}):',
      paperAmount(c.perPerson!),
      bold: true,
    );
  }
  if (c.paymentQr != null && c.paymentQr!.isNotEmpty) {
    // P6-41: the bill's dynamic payment QR (the provider confirms it; the receipt is Rizqim's)
    w.divider();
    w.center("QR orqali to'lash", bold: true);
    w.qr(c.paymentQr!);
    if (c.paymentQrLabel != null) w.center(c.paymentQrLabel!);
  }
  w.divider();
  w.center('*** Bu fiskal chek emas ***', bold: true);
  w.center("Fiskal chek to'lovdan keyin beriladi");
  w.cut();
  return w.build(title: 'Schyot ${c.tableLabel ?? c.orderCode ?? ''}'.trim());
}
