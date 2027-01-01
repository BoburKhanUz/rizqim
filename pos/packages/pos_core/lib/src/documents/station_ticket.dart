import 'common.dart';

/// Markadagi taom.
final class StationTicketItem {
  const StationTicketItem({
    required this.name,
    required this.quantity,
    this.modifiers = const <String>[],
    this.note,
    this.seat,
    this.parts = const <String>[],
    this.brandCode,
  });

  final String name;
  final ItemQuantity quantity;

  /// P6-31: kombo tarkibi ("Asosiy — Lavash (katta)", "Ichimlik — Pepsi 0,4 l").
  final List<String> parts;

  /// "Qazi", "Achchiq".
  final List<String> modifiers;

  /// Qator izohi ("kamroq yog'").
  final String? note;

  /// Mehmon (o'rin) raqami.
  final int? seat;

  /// P6-55 (`multi_brand`): qator brendining qisqa kodi ("BB"); brendsiz qatorda `null`.
  final String? brandCode;
}

/// Sex (oshxona, mangal, bar, choy) markasi: bitta bosqich (`round_no`) taomlari. "Ushlab turish" (`fire_mode =
/// hold`) bo'lsa tayyor bo'lish vaqti bilan; o'chirilgan qatorlar uchun "O'CHIRILDI" markasi.
final class StationTicket {
  const StationTicket({
    required this.stationName,
    required this.sentAt,
    required this.items,
    this.tableLabel,
    this.orderLabel,
    this.orderCode,
    this.orderNumber,
    this.waiter,
    this.round,
    this.guests,
    this.orderNote,
    this.held = false,
    this.dueAt,
    this.isVoid = false,
    this.voidReason,
    this.voidedBy,
    this.isCopy = false,
    this.movedFrom,
    this.dishMoved = false,
  });

  /// "Osh sexi", "Mangal".
  final String stationName;
  final DateTime sentAt;
  final List<StationTicketItem> items;

  /// "Xona 3", "Tapchan 2". Stolsiz bo'lsa `null`.
  final String? tableLabel;

  /// Buyurtma turi: "Olib ketish", "Yetkazish", "Telegram".
  final String? orderLabel;
  final String? orderCode;

  /// Buyurtmaning kunlik raqami (21). Bor bo'lsa qog'ozda kod o'rnida "#21" turadi.
  final int? orderNumber;
  final String? waiter;

  /// Bosqich (`round_no`).
  final int? round;
  final int? guests;
  final String? orderNote;

  /// Hozir pishirilmaydi: [dueAt] da tayyor bo'lishi kerak.
  final bool held;
  final DateTime? dueAt;

  /// "O'CHIRILDI" markasi: bu taomlarni pishirmang.
  final bool isVoid;
  final String? voidReason;
  final String? voidedBy;
  final bool isCopy;

  /// "STOL O'ZGARDI" markasi: taomlar shu joyga atalgan edi, endi [tableLabel] ga chiqadi (qaytadan pishirilmaydi).
  final String? movedFrom;

  /// [movedFrom] bilan: butun stol emas, shu taomlarning o'zi boshqa stolga o'tdi — "KO'CHIRILDI" markasi.
  final bool dishMoved;
}
