import 'package:pos_core/pos_core.dart';

/// The money counted for the Z when the cashier left for "Navbat" (receipts are missing) before closing: it is there
/// again when the page is opened for the same shift. In memory only; gone once the shift is closed.
class ZCountDraft {
  String? _shift;
  Map<int, String> _counts = const <int, String>{};
  ZBankDraft? _bank;

  void keep(String shiftUuid, Map<int, String> counts, ZBankDraft? bank) {
    _shift = shiftUuid;
    _counts = counts;
    _bank = bank;
  }

  /// Banknote → the number typed; `null`: nothing kept for this shift.
  Map<int, String>? countsOf(String shiftUuid) =>
      _shift == shiftUuid && (_counts.isNotEmpty || _bank != null)
      ? _counts
      : null;

  ZBankDraft? bankOf(String shiftUuid) => _shift == shiftUuid ? _bank : null;

  void clear() {
    _shift = null;
    _counts = const <int, String>{};
    _bank = null;
  }
}

/// The bank terminal's day total typed on the same page.
typedef ZBankDraft = ({PosMoney? total, int? count, String note});
