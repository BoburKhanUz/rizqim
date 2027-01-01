import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'decimal_field.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';
import 'unit_choice.dart';

/// One line of the paper as it goes into the stock. What is asked about it is answered in place; anything else opens
/// its sheet.
class LineRow extends StatefulWidget {
  const LineRow({
    super.key,
    required this.row,
    required this.errors,
    required this.field,
    required this.onEdit,
    required this.onNext,
    required this.onOpen,
  });

  final StockRow row;
  final Map<String, String>? errors;
  final FocusNode Function(OpenPlace place) field;
  final ValueChanged<LineEdit> onEdit;
  final ValueChanged<OpenPlace> onNext;
  final VoidCallback onOpen;

  @override
  State<LineRow> createState() => _LineRowState();
}

class _LineRowState extends State<LineRow> {
  /// The two likely ones are shown.
  bool _expanded = false;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final StockRow row = widget.row;
    final StockLine line = row.line;
    final String second = secondLine(tr, row);
    final String quantity = quantityText(tr, row);
    final List<String> reasons = reasonsOf(tr, row);
    // What is asked stands beside its field
    final String? question = row.asks ? reasons.removeAt(0) : null;
    final bool offers =
        (row.isYellow || line.ask != null || !row.answered) &&
        line.options.length > 1;
    final TextStyle strong = RzType.body.copyWith(
      color: c.fg,
      fontWeight: FontWeight.w700,
    );
    final TextStyle muted = RzType.footnote.copyWith(color: c.fgMuted);
    final TextStyle doubt = RzType.footnote.copyWith(
      color: c.warningSoftFg,
      fontWeight: FontWeight.w700,
    );
    return Material(
      key: Key('line-${line.key}'),
      color: row.isYellow ? _yellow(c) : Colors.transparent,
      child: InkWell(
        onTap: offers && !row.asks
            ? () => setState(() => _expanded = !_expanded)
            : widget.onOpen,
        child: Semantics(
          hint: tr.t('stock.edit'),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                _TwoSidesOfLine(
                  name: Text.rich(
                    TextSpan(
                      text: row.target.name,
                      children: <InlineSpan>[
                        if (row.target.isNew)
                          WidgetSpan(
                            alignment: PlaceholderAlignment.middle,
                            child: _NewPill(tr.t('stock.new')),
                          ),
                      ],
                    ),
                    style: strong,
                  ),
                  second: second.isEmpty ? null : Text(second, style: muted),
                  quantity: quantity.isEmpty
                      ? null
                      : Text(quantity, style: strong),
                  amount: row.amount == null
                      ? null
                      : Text(sumText(tr, row.amount), style: muted),
                ),
                if (question != null)
                  ..._questions(context, tr, row, question, doubt),
                for (final String reason in reasons) Text(reason, style: doubt),
                if (offers && (_expanded || row.asks))
                  ..._options(context, tr, row),
                if (widget.errors case final Map<String, String> errors
                    when errors.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: Semantics(
                      liveRegion: true,
                      child: Text(
                        errors.values.toSet().join(' '),
                        style: doubt.copyWith(color: c.dangerSoftFg),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// Paler than a notice, or a page of doubts would be a page of alarms.
  static Color _yellow(RzColors c) => c.warningSoft.a < 1
      ? c.warningSoft
      : Color.alphaBlend(c.warningSoft.withValues(alpha: 0.35), c.surface);

  List<Widget> _questions(
    BuildContext context,
    AppL10n tr,
    StockRow row,
    String question,
    TextStyle style,
  ) => <Widget>[
    if (row.asksQuantity)
      _Question(
        text: Text(question, style: style),
        children: <Widget>[
          if (row.line.units.length > 1)
            UnitChoice(
              units: row.line.units,
              value: row.unit.unit,
              name: row.target.name,
              onChoose: (StockUnit unit) =>
                  widget.onEdit(LineEdit(unit: unit, each: const Typed(null))),
            ),
          _field(
            context,
            tr,
            OpenPlace.quantity,
            label: question,
            value: row.quantityTyped,
            whole: row.unit.unit == StockUnit.piece,
            onChanged: (String? v) =>
                widget.onEdit(LineEdit(quantity: Typed(v))),
          ),
        ],
      ),
    if (row.asksEach case final EachAsk ask)
      _Question(
        text: Text(eachQuestion(tr, ask), style: style),
        children: <Widget>[
          _field(
            context,
            tr,
            OpenPlace.each,
            label: eachQuestion(tr, ask),
            value: row.eachTyped,
            whole: ask.unit == StockUnit.piece,
            onChanged: (String? v) => widget.onEdit(LineEdit(each: Typed(v))),
          ),
        ],
      ),
  ];

  Widget _field(
    BuildContext context,
    AppL10n tr,
    OpenPlace place, {
    required String label,
    required String? value,
    required bool whole,
    required ValueChanged<String?> onChanged,
  }) {
    final RzColors c = context.rz;
    final OutlineInputBorder edge = OutlineInputBorder(
      borderRadius: BorderRadius.circular(RzRadius.control),
      borderSide: BorderSide(color: c.brand, width: 1.5),
    );
    return SizedBox(
      width: 112 * MediaQuery.textScalerOf(context).scale(1).clamp(1, 1.4),
      child: Semantics(
        container: true,
        label: '${widget.row.target.name}: $label',
        child: DecimalField(
          key: Key('field-${widget.row.line.key}-${place.name}'),
          value: value,
          decimals: whole ? 0 : 3,
          focusNode: widget.field(place),
          next: TextInputAction.next,
          onNext: () => widget.onNext(place),
          onChanged: onChanged,
          decoration: InputDecoration(
            filled: true,
            fillColor: c.surface,
            enabledBorder: widget.row.open.contains(place)
                ? edge
                : edge.copyWith(borderSide: BorderSide(color: c.line)),
            focusedBorder: edge.copyWith(
              borderSide: BorderSide(color: c.brand, width: 2),
            ),
          ),
        ),
      ),
    );
  }

  List<Widget> _options(BuildContext context, AppL10n tr, StockRow row) {
    final RzColors c = context.rz;
    final StockLine line = row.line;
    return <Widget>[
      const SizedBox(height: 10),
      IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: <Widget>[
            for (final (int i, StockOption option) in line.options.indexed)
              Expanded(
                child: Material(
                  color: c.surface,
                  clipBehavior: Clip.antiAlias,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(RzRadius.control),
                    side: BorderSide(color: c.line),
                  ),
                  child: ChoiceButton(
                    key: Key('option-${line.key}-$i'),
                    label: optionText(tr, row, option),
                    isChosen: i == row.chosenOption,
                    onTap: () {
                      widget.onEdit(
                        LineEdit(
                          quantity: option.quantity == null
                              ? null
                              : Typed(option.quantity),
                          amount: Typed(option.amount),
                          unit: line.unit,
                        ),
                      );
                      setState(() => _expanded = false);
                    },
                  ),
                ),
              ),
          ],
        ),
      ),
      if (!row.asks)
        Center(
          child: TextButton(
            key: Key('option-${line.key}-other'),
            onPressed: widget.onOpen,
            style: TextButton.styleFrom(
              minimumSize: const Size(64, 48),
              foregroundColor: c.brandSoftFg,
              textStyle: RzType.body.copyWith(fontWeight: FontWeight.w700),
            ),
            child: Text(tr.t('stock.other')),
          ),
        ),
    ];
  }
}

/// A question on the left, what answers it on the right, or under it where both do not fit.
class _Question extends StatelessWidget {
  const _Question({required this.text, required this.children});

  final Widget text;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 8, bottom: 2),
    child: Wrap(
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: 12,
      runSpacing: 6,
      children: <Widget>[
        text,
        Wrap(
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 8,
          runSpacing: 8,
          children: children,
        ),
      ],
    ),
  );
}

/// The name and how the paper has it on the left, the quantity and the sum on the right.
class _TwoSidesOfLine extends StatelessWidget {
  const _TwoSidesOfLine({
    required this.name,
    required this.second,
    required this.quantity,
    required this.amount,
  });

  final Widget name;
  final Widget? second;
  final Widget? quantity;
  final Widget? amount;

  @override
  Widget build(BuildContext context) => TwoSides(
    left: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[name, ?second],
    ),
    right: Column(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: <Widget>[?quantity, ?amount],
    ),
  );
}

class _NewPill extends StatelessWidget {
  const _NewPill(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Padding(
      padding: const EdgeInsets.only(left: 6),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.successSoft,
          borderRadius: BorderRadius.circular(99),
        ),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8),
          child: Text(
            text,
            style: RzType.footnote.copyWith(
              color: c.successSoftFg,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ),
    );
  }
}
