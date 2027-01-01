import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'stock_words.dart';

/// A number with a comma or a dot, whichever is typed, thinly grouped, with the keyboard of numbers. [value] is the
/// decimal string of the server.
class DecimalField extends StatefulWidget {
  const DecimalField({
    super.key,
    required this.value,
    required this.onChanged,
    this.decimals = 3,
    this.focusNode,
    this.decoration,
    this.textAlign = TextAlign.start,
    this.onNext,
    this.next = TextInputAction.done,
  });

  final String? value;
  final ValueChanged<String?> onChanged;

  /// 2 for so'm, 0 for what is counted in whole pieces.
  final int decimals;
  final FocusNode? focusNode;
  final InputDecoration? decoration;
  final TextAlign textAlign;
  final VoidCallback? onNext;
  final TextInputAction next;

  @override
  State<DecimalField> createState() => _DecimalFieldState();
}

class _DecimalFieldState extends State<DecimalField> {
  final TextEditingController _text = TextEditingController();

  /// What was typed last: anything else in [DecimalField.value] came from outside.
  String? _mine;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _show();
  }

  @override
  void didUpdateWidget(DecimalField old) {
    super.didUpdateWidget(old);
    if (widget.value != _mine) _show();
  }

  void _show() {
    _mine = widget.value;
    _text.text = _mine == null ? '' : decimalText(context.tr, _mine!);
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: _text,
    focusNode: widget.focusNode,
    keyboardType: TextInputType.numberWithOptions(decimal: widget.decimals > 0),
    textInputAction: widget.next,
    autocorrect: false,
    enableSuggestions: false,
    inputFormatters: <TextInputFormatter>[
      DecimalFormatter(context.tr, widget.decimals),
    ],
    textAlign: widget.textAlign,
    decoration: widget.decoration,
    style: RzType.headline.copyWith(
      color: context.rz.fg,
      fontFeatures: const <FontFeature>[FontFeature.tabularFigures()],
    ),
    // The question above it stays in sight too
    scrollPadding: const EdgeInsets.fromLTRB(20, 96, 20, 40),
    onChanged: (String text) =>
        widget.onChanged(_mine = typedDecimal(text, widget.decimals)),
    onEditingComplete: widget.onNext,
  );
}

/// As `Decimals.typed`; of whole pieces nothing after the comma is taken.
String? typedDecimal(String raw, int decimals) => decimals > 0
    ? Decimals.typed(raw, decimals: decimals)
    : Decimals.typed(raw.split(RegExp('[.,]')).first);

/// Groups the digits while they are typed and keeps the cursor behind the same one.
class DecimalFormatter extends TextInputFormatter {
  const DecimalFormatter(this._tr, this._decimals);

  final AppL10n _tr;
  final int _decimals;

  static final RegExp _sign = RegExp('[0-9.,]');

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue before,
    TextEditingValue now,
  ) {
    final String? value = typedDecimal(now.text, _decimals);
    final String text = value == null ? '' : decimalText(_tr, value);
    final int cursor = now.selection.end < 0
        ? now.text.length
        : now.selection.end;
    int after = _sign.allMatches(now.text.substring(cursor)).length;
    int at = text.length;
    while (at > 0 && after > 0) {
      if (_sign.hasMatch(text[--at])) after--;
    }
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: at),
    );
  }
}
