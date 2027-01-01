import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Shu qurilmaning kassa sozlamalari (serverga yuborilmaydi): yangi onlayn buyurtma ovozi va printerning qog'oz eni
/// hamda "matnni rasm sifatida" tanlovi (server sozlamasi ustidan; masalan 80 mm deb kiritilgan printerga 58 mm qog'oz
/// qo'yilgan bo'lsa), cheklarning ko'rinishi va harflari.
class CashierPrefs extends ChangeNotifier {
  CashierPrefs._();

  /// Ilova bo'yicha bitta nusxa.
  static final CashierPrefs instance = CashierPrefs._();

  static const String _soundKey = 'cashier.sound';
  static const String _updateKey = 'cashier.update_dismissed_on';
  static const String _paperKey = 'cashier.printer_paper.';
  static const String _imageKey = 'cashier.printer_image.';
  static const String _countKey = 'cashier.last_count.';
  static const String _receiptKey = 'cashier.receipt_look';
  static const String _kitchenKey = 'cashier.kitchen_look';
  static const String _lettersKey = 'cashier.printer_letters';
  static const String _fiscalKey = 'cashier.fiscal_mode.';

  bool _sound = true;
  String? _updateDismissedOn;
  final Map<String, int> _paper = <String, int>{};
  final Map<String, bool> _image = <String, bool>{};
  final Map<String, PosLastClose> _count = <String, PosLastClose>{};
  final Map<String, bool> _fiscal = <String, bool>{};
  PaperLook _receiptLook = PaperLook.simple;
  PaperLook _kitchenLook = PaperLook.full;
  bool? _printerLetters;
  Future<void>? _loading;

  /// Testlar matnni printerga ketgan baytlardan o'qiydi: ular uchun tanlanmagan holat — printerning o'z harflari.
  @visibleForTesting
  static bool printerLettersByDefault = false;

  /// Sotuv, qaytarish, bo'nak va kredit cheklari.
  PaperLook get receiptLook => _receiptLook;

  /// Oshxona cheki.
  PaperLook get kitchenLook => _kitchenLook;

  /// "Oddiy" harflar: printerning o'ziniki (eski va sekin printerlar uchun); aks holda "Chiroyli" — rasm.
  bool get printerLetters => _printerLetters ?? printerLettersByDefault;

  /// Restoran ([store]) fiskal chek beradimi: oxirgi ro'yxatdan o'tgan chekdan. Hali noma'lum — beradi: kutilayotgan
  /// chek yashirilmasin.
  bool fiscalModeOf(String store) => _fiscal[store] ?? true;

  /// Yangi onlayn buyurtma kelganda ovoz.
  bool get sound => _sound;

  /// M5 S5: "Yangi versiya" lentasi yopilgan kun (`yyyy-MM-dd`, qurilma vaqti); `null` — yopilmagan.
  String? get updateDismissedOn => _updateDismissedOn;

  /// Printer (`server-<id>`) uchun qurilmada tanlangan qog'oz eni (mm); `null` — server sozlamasi.
  int? paperOf(String printerId) => _paper[printerId];

  /// Printer uchun qurilmada tanlangan "matnni rasm sifatida"; `null` — server sozlamasi.
  bool? imageOf(String printerId) => _image[printerId];

  /// Wave L: what this till remembers of the last close of its drawer ([drawer]: device and branch), for when the server
  /// cannot tell (no internet, or an older one); `null`: nothing.
  PosLastClose? lastCountOf(String drawer) => _count[drawer];

  /// Saqlangan qiymatlarni o'qiydi (bir marta).
  Future<void> load() => _loading ??= _load();

  Future<void> _load() async {
    try {
      final SharedPreferences p = await SharedPreferences.getInstance();
      _sound = p.getBool(_soundKey) ?? true;
      _updateDismissedOn = p.getString(_updateKey);
      _receiptLook =
          PaperLook.fromValue(p.getString(_receiptKey)) ?? _receiptLook;
      _kitchenLook =
          PaperLook.fromValue(p.getString(_kitchenKey)) ?? _kitchenLook;
      _printerLetters = p.getBool(_lettersKey) ?? _printerLetters;
      for (final String key in p.getKeys()) {
        if (key.startsWith(_paperKey)) {
          final int? v = p.getInt(key);
          if (v != null) _paper[key.substring(_paperKey.length)] = v;
        } else if (key.startsWith(_imageKey)) {
          final bool? v = p.getBool(key);
          if (v != null) _image[key.substring(_imageKey.length)] = v;
        } else if (key.startsWith(_fiscalKey)) {
          final bool? v = p.getBool(key);
          if (v != null) {
            _fiscal.putIfAbsent(key.substring(_fiscalKey.length), () => v);
          }
        } else if (key.startsWith(_countKey)) {
          final PosLastClose? v = _readCount(p.getString(key));
          if (v != null) {
            _count.putIfAbsent(key.substring(_countKey.length), () => v);
          }
        }
      }
      notifyListeners();
    } on Object {
      // O'qib bo'lmadi: standart qiymatlar
    }
  }

  Future<void> setSound(bool on) async {
    _sound = on;
    notifyListeners();
    await _write((SharedPreferences p) => p.setBool(_soundKey, on));
  }

  /// M5 S5: lenta [day] kuni yopildi (shu kun qayta chiqmaydi).
  Future<void> setUpdateDismissedOn(String day) async {
    _updateDismissedOn = day;
    notifyListeners();
    await _write((SharedPreferences p) => p.setString(_updateKey, day));
  }

  Future<void> setPaper(String printerId, int mm) async {
    _paper[printerId] = mm;
    notifyListeners();
    await _write((SharedPreferences p) => p.setInt('$_paperKey$printerId', mm));
  }

  Future<void> setImage(String printerId, bool on) async {
    _image[printerId] = on;
    notifyListeners();
    await _write(
      (SharedPreferences p) => p.setBool('$_imageKey$printerId', on),
    );
  }

  Future<void> setReceiptLook(PaperLook look) async {
    _receiptLook = look;
    notifyListeners();
    await _write((SharedPreferences p) => p.setString(_receiptKey, look.value));
  }

  Future<void> setKitchenLook(PaperLook look) async {
    _kitchenLook = look;
    notifyListeners();
    await _write((SharedPreferences p) => p.setString(_kitchenKey, look.value));
  }

  Future<void> setPrinterLetters(bool on) async {
    _printerLetters = on;
    notifyListeners();
    await _write((SharedPreferences p) => p.setBool(_lettersKey, on));
  }

  Future<void> setFiscalMode(String store, bool on) async {
    if (_fiscal[store] == on) return;
    _fiscal[store] = on;
    notifyListeners();
    await _write((SharedPreferences p) => p.setBool('$_fiscalKey$store', on));
  }

  Future<void> setLastCount(String drawer, PosLastClose close) async {
    _count[drawer] = close;
    notifyListeners();
    await _write(
      (SharedPreferences p) =>
          p.setString('$_countKey$drawer', jsonEncode(close.toJson())),
    );
  }

  static PosLastClose? _readCount(String? kept) {
    try {
      return kept == null
          ? null
          : PosLastClose.fromJson(PosJson.of(jsonDecode(kept)));
    } on Object {
      return null;
    }
  }

  Future<void> _write(Future<bool> Function(SharedPreferences p) write) async {
    try {
      await write(await SharedPreferences.getInstance());
    } on Object {
      // Saqlanmadi: shu ishga tushirishda ishlaydi
    }
  }

  /// Server sozlamasi ustiga qurilmadagi tanlovlar. "Chiroyli" harflarda har qog'oz rasm bo'lib ketadi; yorliq
  /// printeriga ([PrinterLanguage.tspl]) bu tegishli emas.
  PrinterConfig apply(PrinterConfig config) {
    final int? mm = _paper[config.id];
    final bool? image =
        config.language == PrinterLanguage.escpos && !printerLetters
        ? true
        : _image[config.id];
    if (mm == null && image == null) return config;
    return config.copyWith(
      paper: mm == null ? null : PaperWidth.fromMillimetres(mm),
      textMode: image == null
          ? null
          : (image ? PrintTextMode.image : PrintTextMode.auto),
    );
  }

  /// Testlar uchun: standart holatga qaytaradi.
  @visibleForTesting
  void reset() {
    _sound = true;
    _updateDismissedOn = null;
    _paper.clear();
    _image.clear();
    _count.clear();
    _fiscal.clear();
    _receiptLook = PaperLook.simple;
    _kitchenLook = PaperLook.full;
    _printerLetters = null;
    _loading = null;
  }
}
