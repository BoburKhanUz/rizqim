import '../documents/pre_check.dart';
import '../format.dart';
import '../print/paper_block.dart';
import '../print/print_line.dart';
import '../print/print_writer.dart';
import 'receipt_layout.dart';

/// Hisob (ekranda "schyot") → qatorlar: mehmonga to'lovdan oldin beriladi; qayta chop etilsa "NUSXA".
PrintLayout layoutPreCheck(PreCheck c, PaperWidth paper) {
  final PrintWriter w = PrintWriter(paper);
  writeStoreName(w, c.header);
  w.divider('=');
  if (c.isCopy) writeCopyMark(w);
  w.pair(
    c.tableLabel ?? '',
    <String>[
      'Hisob',
      ?(c.orderNumber == null ? c.orderCode : '#${c.orderNumber}'),
      if (c.billLabel != null) '(${c.billLabel})',
    ].join(' '),
    leftBold: true,
  );
  w.pair(
    c.waiter == null ? '' : 'Ofitsiant: ${c.waiter}',
    formatReceiptDateTime(c.printedAt),
  );
  if (c.guests != null) w.text('Mehmonlar: ${c.guests}');
  w.divider();
  w.table(<PaperRow>[
    for (final PreCheckItem item in c.items)
      PaperRow(
        name: item.name,
        quantity: item.quantity.label,
        price: paperAmount(item.unitPrice),
        amount: paperAmount(item.amount),
        // P6-31: a combo's parts, without prices
        notes: <String>[
          ...item.parts,
          for (final String m in item.modifiers) '+ $m',
        ],
      ),
  ]);
  if (c.charges.isNotEmpty) {
    w.divider();
    w.pair('Taomlar:', paperAmount(c.itemsTotal));
    for (final BillCharge charge in c.charges) {
      w.pair('${charge.title}:', paperAmount(charge.amount));
      if (charge.note != null) {
        w.text(charge.note!, indent: 2, font: PaperFont.note);
      }
    }
  }
  w.divider('=');
  w.total('JAMI', paperAmount(c.total));
  if (!c.prepaid.isZero) {
    w.pair('Zaklad:', '-${paperAmount(c.prepaid)}');
    w.total("TO'LASH KERAK", paperAmount(c.toPay));
  }
  if (c.perPerson != null) {
    w.pair(
      'Kishi boshiga (${c.shares}):',
      paperAmount(c.perPerson!),
      bold: true,
    );
  }
  w.divider('=');
  if (c.paymentQr != null && c.paymentQr!.isNotEmpty) {
    // P6-41: the bill's dynamic payment QR (the provider confirms it; the receipt is Rizqim's)
    w.center("QR orqali to'lash", bold: true);
    w.qr(c.paymentQr!);
    if (c.paymentQrLabel != null) w.center(c.paymentQrLabel!);
    w.divider('=');
  }
  writeThanks(w, 'Tashrifingiz uchun rahmat!', phone: c.header.phone);
  w.cut();
  return w.build(title: 'Schyot ${c.tableLabel ?? c.orderCode ?? ''}'.trim());
}
