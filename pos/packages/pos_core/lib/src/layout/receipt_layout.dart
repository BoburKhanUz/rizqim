import '../documents/common.dart';
import '../documents/fiscal_receipt.dart';
import '../format.dart';
import '../money.dart';
import '../print/paper_block.dart';
import '../print/print_line.dart';
import '../print/print_writer.dart';

/// Qog'ozdagi summa: oddiy bo'shliq bilan (printer kodlash jadvalida ajralmas bo'shliq bo'lmasligi mumkin).
String paperAmount(PosMoney m) => m.formatAmount(separator: ' ');

/// Valyuta bilan: "450 000 so'm".
String paperMoney(PosMoney m) => m.format(separator: ' ');

/// Do'kon nomi (qalin, katta).
void writeStoreName(PrintWriter w, ReceiptHeader h) =>
    w.center(h.storeName, bold: true, size: PrintTextSize.large);

/// Do'kon sarlavhasi: nom, yuridik nom va STIR, manzil va telefon.
void writeHeader(PrintWriter w, ReceiptHeader h) {
  writeStoreName(w, h);
  w.facts(<String>[?h.legalName, if (h.tin != null) 'STIR ${h.tin}']);
  w.facts(<String>[?h.address, ?h.phone]);
}

/// "NUSXA" belgisi (qayta chop etilgan hujjat).
void writeCopyMark(PrintWriter w) => w.center(
  ' NUSXA ',
  bold: true,
  size: PrintTextSize.large,
  inverted: true,
  font: PaperFont.title,
);

/// Oxirgi so'z: rahmat va (to'liq sarlavhasiz qog'ozda) telefon.
void writeThanks(PrintWriter w, String thanks, {String? phone}) {
  w.center(thanks, bold: true, font: PaperFont.strong);
  if (phone != null) w.center(phone);
}

/// Chek raqami qog'ozda: buyurtmaning birinchi cheki — uning kodi ("#21"), keyingisi "#21-2", boshqasi o'zi.
String _receiptNumber(FiscalReceipt r) {
  final String? code = r.orderCode;
  if (code == null) return r.number;
  final String bare = code.startsWith('#') ? code.substring(1) : code;
  final int? number = int.tryParse(r.number);
  if (r.number == bare ||
      r.number == '$bare-1' ||
      (number != null && number == int.tryParse(bare))) {
    return code;
  }
  return r.number.startsWith('$bare-') ? '#${r.number}' : r.number;
}

/// Chek (sotuv, qaytarish, bo'nak, kredit) → qatorlar. Fiskal rejim yoqiq bo'lsa ([FiscalReceipt.fiscalMode]) har
/// doim to'liq ko'rinish: soliq talab qiladigan ma'lumot sozlama bilan yashirilmaydi.
PrintLayout layoutFiscalReceipt(
  FiscalReceipt r,
  PaperWidth paper, {
  PaperLook look = PaperLook.full,
}) {
  final bool full = r.fiscalMode || look == PaperLook.full;
  final PrintWriter w = PrintWriter(paper);
  final String number = _receiptNumber(r);
  final String? order =
      r.orderCode != null && !number.contains(r.orderCode!.replaceAll('#', ''))
      ? r.orderCode
      : null;
  if (full) {
    writeHeader(w, r.header);
    w.divider('=');
    w.center(r.type.title, bold: true, size: PrintTextSize.tall);
    if (r.isCopy) writeCopyMark(w);
    w.divider();
    w.pair('Chek:', number);
    w.pair('Sana:', formatReceiptDateTime(r.issuedAt));
    if (r.cashier != null) w.pair('Kassir:', r.cashier!);
    if (r.tableLabel != null) {
      w.pair('Joy:', r.tableLabel!, rightBold: true);
    }
    if (r.guests != null) w.pair('Mehmonlar:', '${r.guests}');
    if (order != null) w.pair('Buyurtma:', order);
    if (r.customerName != null) w.pair('Mijoz:', r.customerName!);
  } else {
    writeStoreName(w, r.header);
    w.divider('=');
    if (r.type != FiscalReceiptType.sale) {
      w.center(r.type.title, bold: true, size: PrintTextSize.tall);
      w.divider();
    }
    if (r.isCopy) writeCopyMark(w);
    w.pair(r.tableLabel ?? '', 'Chek $number', leftBold: true);
    w.pair(
      r.cashier == null ? '' : 'Kassir: ${r.cashier}',
      formatReceiptDateTime(r.issuedAt),
    );
    if (order != null) w.text('Buyurtma: $order');
    if (r.customerName != null) w.text('Mijoz: ${r.customerName}');
  }
  w.divider();
  w.table(<PaperRow>[
    for (final ReceiptLine line in r.lines)
      PaperRow(
        name: line.name,
        quantity: line.quantity.label,
        price: paperAmount(line.unitPrice),
        amount: paperAmount(line.amount),
        // P6-31 (owner decision 30.10.2026): a combo's parts under its line, without prices
        notes: line.parts,
        discount: line.discount.isZero
            ? null
            : '-${paperAmount(line.discount)}',
        fine: <String>[
          if (full) ...<String>[
            if (line.mxikCode != null) 'MXIK: ${line.mxikCode}',
            if (line.packageCode != null) 'Qadoq: ${line.packageCode}',
            if (line.hasVat)
              'QQS ${formatPercent(line.vatRate!)}%: ${paperAmount(line.vat)}'
            else if (r.fiscalMode && r.type.hasFiscalSign)
              'QQSsiz',
          ],
        ],
      ),
  ]);
  w.divider('=');
  w.total(
    r.type == FiscalReceiptType.refund ? 'QAYTARILDI' : 'JAMI',
    paperAmount(r.total),
  );
  if (full) {
    for (final VatTotal vat in r.vatTotals) {
      w.pair(
        'Shu jumladan QQS ${vat.rate}%:',
        paperAmount(vat.amount),
        font: PaperFont.note,
      );
    }
  }
  if (r.showsDiscountTotal) {
    // The lines are already after the discount: it is told, not taken again
    final String? percent = r.discountPercent;
    w.pair(
      percent == null
          ? 'Berilgan chegirma:'
          : 'Berilgan chegirma ${formatPercent(percent)}%:',
      paperAmount(r.discount),
    );
  }
  if (r.payments.isNotEmpty ||
      !r.change.isZero ||
      r.remainingDebt != null ||
      r.noFiscalReceipt) {
    w.divider('=');
  }
  for (final ReceiptPayment p in r.payments) {
    w.pair('${p.label}:', paperAmount(p.amount), rightBold: true);
    if (p.reference != null) {
      w.text('Tranzaksiya: ${p.reference}', indent: 2, font: PaperFont.note);
    }
  }
  // The fiscal receipt names the form of the payment; one tender already says it
  final FiscalPaymentForm? form = r.paymentForm;
  if (r.fiscalMode && form != null && r.payments.length > 1) {
    w.pair("To'lov shakli:", form.label);
  }
  if (!r.change.isZero) w.pair('Qaytim:', paperAmount(r.change));
  if (r.remainingDebt != null) {
    w.pair('Qolgan qarz:', paperAmount(r.remainingDebt!), bold: true);
  }
  // Nothing was paid: no fiscal receipt exists or will come
  if (r.noFiscalReceipt) w.center("To'lovsiz yopildi", bold: true);
  if (r.note != null) {
    w.divider();
    w.text(r.note!);
  }
  if (r.type == FiscalReceiptType.advance) {
    w.center('Bu pul keyin hisobdan ayiriladi.');
  }
  if (r.fiscalMode) _writeFiscal(w, r);
  w.divider(full ? '-' : '=');
  writeThanks(w, r.footer, phone: full ? null : r.header.phone);
  w.cut();
  return w.build(title: '${r.type.title} ${r.number}');
}

void _writeFiscal(PrintWriter w, FiscalReceipt r) {
  w.divider();
  final FiscalInfo? f = r.fiscal;
  if (r.noFiscalReceipt) {
    w.center('Fiskal chek berilmaydi');
  } else if (r.type.hasFiscalSign) {
    if (f == null || (f.fiscalSign == null && !f.madeElsewhere)) {
      w.center("Fiskal ma'lumot kutilmoqda", bold: true);
      w.center('Chek fiskal belgisi keyinroq beriladi');
      return;
    }
    final List<String> facts = <String>[
      if (f.terminalId != null) 'Kassa: ${f.terminalId}',
      if (f.fiscalModuleId != null) 'FM: ${f.fiscalModuleId}',
      if (f.fiscalNumber != null) 'Fiskal chek: ${f.fiscalNumber}',
      if (f.fiscalSign != null) 'Fiskal belgi: ${f.fiscalSign}',
      if (f.madeElsewhere) 'Fiskal chek boshqa kassada chiqarilgan.',
    ];
    if (f.qrUrl != null) {
      w.qr(
        f.qrUrl!,
        moduleSize: w.paper == PaperWidth.mm58 ? 5 : 6,
        beside: facts,
      );
    } else {
      for (final String fact in facts) {
        w.text(fact, font: PaperFont.note);
      }
    }
  } else {
    // Bo'nak va kredit chekida ham kassa (fiskal modul) ko'rsatiladi, agar server aytgan bo'lsa
    if (f?.terminalId != null) w.text('Kassa: ${f!.terminalId}');
    w.center(
      r.type == FiscalReceiptType.advance
          ? "Bo'nak chekida fiskal belgi va QR kod bo'lmaydi."
          : "Kredit chekida fiskal belgi va QR kod bo'lmaydi.",
      font: PaperFont.note,
    );
  }
}
