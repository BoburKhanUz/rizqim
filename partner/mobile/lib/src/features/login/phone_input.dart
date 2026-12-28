// The courier app's lib/src/features/login/phone_input.dart, unchanged: step U moves both copies to rizqim_mobile (docs/PHASE8_PLAN.md section 7).
import 'package:flutter/services.dart';

/// Types an Uzbek phone number: the nine digits after `+998`, grouped as they are said (`90 123 45 67`). A number
/// that is pasted or filled in by the phone with its country code loses it here.
class PhoneInput extends TextInputFormatter {
  const PhoneInput();

  static const String countryCode = '+998';
  static const int digits = 9;

  /// [text] as the field shows it.
  static String format(String text) {
    String only = text.replaceAll(RegExp(r'\D'), '');
    // Nine digits may start with 998 themselves: only what is too long carries the country code
    if (only.length > digits && only.startsWith('998')) {
      only = only.substring(3);
    }
    if (only.length > digits) only = only.substring(0, digits);
    final StringBuffer out = StringBuffer();
    for (int i = 0; i < only.length; i++) {
      if (i == 2 || i == 5 || i == 7) out.write(' ');
      out.write(only[i]);
    }
    return out.toString();
  }

  /// The whole number of what the field shows.
  static String full(String shown) =>
      '$countryCode${shown.replaceAll(RegExp(r'\D'), '')}';

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final String text = format(newValue.text);
    // The cursor stays behind the digit it was behind
    final int end = newValue.selection.end.clamp(0, newValue.text.length);
    final int after = newValue.text
        .substring(end)
        .replaceAll(RegExp(r'\D'), '')
        .length;
    int at = text.length;
    for (int left = after; left > 0 && at > 0; at--) {
      if (text[at - 1] != ' ') left--;
    }
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: at),
    );
  }
}
