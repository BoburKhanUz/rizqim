import '../money.dart';
import 'common.dart';

/// Schyotdagi qo'shimcha qator turi. Har biri taomlardan alohida qatorda chiqadi (research R3, R4, R6).
enum BillChargeKind {
  roomFee('Xona puli'),
  placeFee('Joy puli'),
  serviceCharge('Xizmat haqi'),
  minSpendTopUp("Minimal summaga qo'shimcha"),

  /// P6-34: qadoq qatori (paket, stakan), [BillCharge.label] — qadoq nomi.
  packaging('Qadoq'),
  discount('Chegirma');

  const BillChargeKind(this.label);

  final String label;
}

/// Schyotdagi qo'shimcha qator: xona puli, xizmat haqi, minimal summaga to'ldirish, chegirma (manfiy).
final class BillCharge {
  const BillCharge(
    this.kind,
    this.amount, {
    this.percent,
    this.label,
    this.note,
  });

  final BillChargeKind kind;

  /// Chegirma uchun manfiy.
  final PosMoney amount;

  /// Xizmat haqi yoki chegirma foizi (`"10"`).
  final String? percent;

  /// Turdan boshqa nom kerak bo'lsa ("Xona puli (dam olish kuni)").
  final String? label;

  /// Qator ostidagi izoh (P6-22: xizmat haqi e'loni, "Xizmat haqi: zalda 15%...").
  final String? note;

  String get title {
    final String base = label ?? kind.label;
    return percent == null ? base : '$base ${formatPercent(percent!)}%';
  }
}

/// Schyotdagi taom qatori.
final class PreCheckItem {
  const PreCheckItem({
    required this.name,
    required this.quantity,
    required this.unitPrice,
    required this.amount,
    this.modifiers = const <String>[],
    this.parts = const <String>[],
  });

  final String name;
  final ItemQuantity quantity;
  final PosMoney unitPrice;

  /// Qator jami (modifikatorlar bilan).
  final PosMoney amount;

  /// "Qazi", "Bedana tuxumi x2".
  final List<String> modifiers;

  /// P6-31: kombo tarkibi, narxsiz ("Ichimlik — 0,4 l Pepsi").
  final List<String> parts;
}

/// Hisob (pre-check, ekranda "schyot"): mehmonga to'lovdan oldin beriladi. Qayta chop etilsa "NUSXA".
final class PreCheck {
  const PreCheck({
    required this.header,
    required this.printedAt,
    required this.items,
    this.tableLabel,
    this.waiter,
    this.guests,
    this.orderCode,
    this.orderNumber,
    this.billLabel,
    this.charges = const <BillCharge>[],
    this.prepaid = PosMoney.zero,
    this.splitCount,
    this.isCopy = false,
    this.paymentQr,
    this.paymentQrLabel,
  });

  final ReceiptHeader header;
  final DateTime printedAt;
  final List<PreCheckItem> items;
  final String? tableLabel;
  final String? waiter;
  final int? guests;
  final String? orderCode;

  /// Buyurtmaning kunlik raqami (21). Bor bo'lsa qog'ozda kod o'rnida "#21" turadi.
  final int? orderNumber;

  /// Bo'lingan schyot: "2/3".
  final String? billLabel;
  final List<BillCharge> charges;

  /// Avans (bron bo'nagi) — to'lanadigan summadan ayiriladi.
  final PosMoney prepaid;

  /// Kishi boshiga summa uchun ulushlar soni; `null` bo'lsa [guests] (1 dan katta bo'lsa).
  final int? splitCount;
  final bool isCopy;

  /// P6-41: dinamik to'lov QR'i (Click/Payme havolasi yoki UzQR EMV qatori) — schyot ostida chop etiladi, mijoz telefon
  /// bilan to'laydi; `null` — QR yo'q.
  final String? paymentQr;

  /// QR ostidagi yozuv ("Click orqali to'lang: 143 000 so'm").
  final String? paymentQrLabel;

  PosMoney get itemsTotal =>
      PosMoney.sum(items.map((PreCheckItem i) => i.amount));

  PosMoney get total =>
      itemsTotal + PosMoney.sum(charges.map((BillCharge c) => c.amount));

  /// To'lanadigan summa (avansdan keyin, manfiy bo'lmaydi).
  PosMoney get toPay {
    final PosMoney rest = total - prepaid;
    return rest.isNegative ? PosMoney.zero : rest;
  }

  /// Kishi boshiga necha ulush ([splitCount] yoki mehmonlar soni); 1 yoki noma'lum — `null`.
  int? get shares {
    final int? n = splitCount ?? guests;
    return (n != null && n > 1) ? n : null;
  }

  /// Bir kishiga (butun so'mda, eng katta ulush): to'lanadigan summa teng bo'linadi.
  PosMoney? get perPerson {
    final int? n = shares;
    if (n == null) return null;
    return toPay.splitEqually(n).first;
  }
}
