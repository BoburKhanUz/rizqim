String _pad2(int n) => n.toString().padLeft(2, '0');

/// The zone of the store (IANA name, from the bootstrap) for what the till prints; set by the app. `null`, or a
/// `null` answer: Asia/Tashkent.
String? Function()? receiptZone;

// The zones the product is sold in: none of them has daylight saving time, so a fixed difference to UTC is the whole
// rule (no zone database on the till).
const Map<String, int> _zoneHours = <String, int>{
  'Asia/Tashkent': 5,
  'Asia/Samarkand': 5,
  'Asia/Dushanbe': 5,
  'Asia/Ashgabat': 5,
  'Asia/Almaty': 5,
  'Asia/Qyzylorda': 5,
  'Asia/Aqtobe': 5,
  'Asia/Bishkek': 6,
  'UTC': 0,
  'Etc/UTC': 0,
};

/// [at] as the clock on the store's wall shows it: a value whose fields (day, hour, minute) are the store's local
/// time, whatever zone the device is set to (a tablet left on UTC with the time typed by hand prints the right hour).
/// [zone]: the store's IANA zone; unknown or `null`: Asia/Tashkent. For formatting only ([formatReceiptDateTime]):
/// the value is not the instant any more.
DateTime storeWallTime(DateTime at, {String? zone}) =>
    at.toUtc().add(Duration(hours: _zoneHours[zone] ?? 5));

extension StoreWallTime on DateTime {
  /// [storeWallTime] in the store's zone ([receiptZone]).
  DateTime toStoreTime() => storeWallTime(this, zone: receiptZone?.call());
}

/// Chekdagi sana: "21.10.2026". Qiymat qanday berilsa shunday (do'kon vaqtiga o'tkazish chaqiruvchida: [StoreWallTime.toStoreTime]).
String formatReceiptDate(DateTime d) =>
    '${_pad2(d.day)}.${_pad2(d.month)}.${d.year}';

/// "20:15" (24 soat).
String formatReceiptTime(DateTime d) => '${_pad2(d.hour)}:${_pad2(d.minute)}';

/// "21.10.2026 20:15".
String formatReceiptDateTime(DateTime d) =>
    '${formatReceiptDate(d)} ${formatReceiptTime(d)}';

/// Xona qancha vaqt ochiq: "0:45", "5:30", "26:05" (soat:daqiqa; kunga o'tkazilmaydi). Manfiy — "0:00".
String formatOpenDuration(Duration d) {
  if (d.isNegative) return '0:00';
  return '${d.inHours}:${_pad2(d.inMinutes % 60)}';
}

/// "12 kishi" kabi son + so'z (o'zbek tilida ko'plik qo'shimchasi songa qo'shilmaydi).
String countLabel(int count, String noun) => '$count $noun';
