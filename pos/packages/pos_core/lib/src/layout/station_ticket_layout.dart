import '../documents/station_ticket.dart';
import '../format.dart';
import '../print/paper_block.dart';
import '../print/print_line.dart';
import '../print/print_writer.dart';

/// Oshxona cheki → qatorlar. Uzoqdan o'qilishi uchun joy va taomlar katta harfda; narx yo'q.
///
/// "To'liq" ko'rinishda sex nomi va "1-yuborish" bor. "Sodda" da ikkalasi yo'q, lekin ikkinchi va keyingi yuborish har
/// doim aytiladi (oshpaz uni birinchisining nusxasi deb o'ylamasin), sex nomi esa [tellStation] bo'lsa (buyurtma bir
/// necha sexga ketgan) qoladi.
PrintLayout layoutStationTicket(
  StationTicket t,
  PaperWidth paper, {
  PaperLook look = PaperLook.full,
  bool tellStation = false,
}) {
  final PrintWriter w = PrintWriter(paper);
  void banner(String text) => w.center(
    ' $text ',
    bold: true,
    size: PrintTextSize.large,
    inverted: true,
  );

  final String? movedFrom = t.movedFrom;
  final String movedTitle = t.dishMoved ? "KO'CHIRILDI" : "STOL O'ZGARDI";
  if (t.isVoid) {
    banner("O'CHIRILDI");
    w.center('Bu taomlarni tayyorlamang!', bold: true, font: PaperFont.strong);
  }
  if (movedFrom != null) {
    banner(movedTitle);
    w.center('Qaytadan tayyorlamang!', bold: true, font: PaperFont.strong);
  }
  if (t.isCopy) banner('NUSXA');
  if (movedFrom != null) {
    w.text('Oldin: $movedFrom', font: PaperFont.strong);
  }
  final String place = t.tableLabel ?? t.orderLabel ?? '';
  final String? code = t.orderCode;
  // The code is long: beside the place it would break the place's name into two lines
  final bool codeBelow =
      t.orderNumber == null && code != null && place.isNotEmpty;
  w.pair(
    movedFrom == null || place.isEmpty ? place : 'Endi: $place',
    t.orderNumber != null ? '#${t.orderNumber}' : (codeBelow ? '' : code ?? ''),
    bold: true,
    size: PrintTextSize.large,
    rightFont: PaperFont.code,
  );
  if (t.tableLabel != null && t.orderLabel != null) w.text(t.orderLabel!);
  if (codeBelow) w.text('Buyurtma: $code', font: PaperFont.note);

  final bool full = look == PaperLook.full;
  final String station = full || tellStation ? t.stationName : '';
  final int? round = t.round;
  final bool later = round != null && round > 1;
  final String sending = round != null && (full || later)
      ? '$round-yuborish'
      : '';
  final String waiter = t.waiter == null ? '' : 'Ofitsiant: ${t.waiter}';
  final String time = formatReceiptTime(t.sentAt);
  if (station.isEmpty) {
    w.pair(waiter, time);
    if (sending.isNotEmpty) w.pair('', sending, bold: later);
  } else {
    w.pair(station, time);
    if (waiter.isNotEmpty || sending.isNotEmpty) {
      w.pair(waiter, sending, rightBold: later);
    }
  }
  if (t.guests != null) w.text('Mehmonlar: ${t.guests}');
  // P6-55: a branded ticket names its brands under the header
  final Set<String> brands = <String>{
    for (final StationTicketItem item in t.items) ?_brandOf(item),
  };
  if (brands.isNotEmpty) w.text('Brend: ${brands.join(', ')}', bold: true);
  w.divider('=');

  w.dishes(<PaperDish>[
    for (final StationTicketItem item in t.items)
      PaperDish(
        quantity: item.quantity.label,
        counted: !item.quantity.unit.isMeasured,
        off: t.isVoid,
        moved: movedFrom != null,
        brand: _brandOf(item),
        name: item.seat == null
            ? item.name
            : "${item.name} (${item.seat}-o'rin)",
        notes: <String>[
          for (final String part in item.parts) '- $part',
          for (final String m in item.modifiers) '+ $m',
        ],
        warning: item.note == null || item.note!.trim().isEmpty
            ? null
            : item.note!.trim(),
      ),
  ]);
  w.divider('=');
  if (t.held) {
    w.center(
      ' USHLAB TURING ',
      bold: true,
      size: PrintTextSize.tall,
      inverted: true,
      font: PaperFont.code,
    );
  }
  if (t.dueAt != null) {
    w.center(
      "Tayyor bo'lsin: ${formatReceiptTime(t.dueAt!)}",
      bold: true,
      size: t.held ? PrintTextSize.tall : PrintTextSize.normal,
      font: t.held ? PaperFont.code : PaperFont.strong,
    );
  }
  if (t.orderNote != null && t.orderNote!.trim().isNotEmpty) {
    w.text('Izoh: ${t.orderNote!.trim()}', bold: true, font: PaperFont.strong);
  }
  if (t.isVoid) {
    if (t.voidReason != null) w.text('Sabab: ${t.voidReason}');
    if (t.voidedBy != null) w.text("O'chirdi: ${t.voidedBy}");
  }
  w.cut();
  return w.build(
    title:
        '${t.isVoid
            ? "O'CHIRILDI"
            : movedFrom != null
            ? movedTitle
            : 'Oshxona cheki'}: ${t.stationName}'
        '${t.tableLabel == null ? '' : ', ${t.tableLabel}'}',
  );
}

String? _brandOf(StationTicketItem item) {
  final String code = (item.brandCode ?? '').trim().toUpperCase();
  return code.isEmpty ? null : code;
}
