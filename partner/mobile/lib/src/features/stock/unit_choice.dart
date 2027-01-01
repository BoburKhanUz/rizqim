import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'stock_words.dart';

/// "bog'lam | kg".
class UnitChoice extends StatelessWidget {
  const UnitChoice({
    super.key,
    required this.units,
    required this.value,
    required this.name,
    required this.onChoose,
  });

  final List<UnitOption> units;
  final StockUnit value;
  final String name;
  final ValueChanged<StockUnit> onChoose;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: '${tr.t('stock.unit')}: $name',
      child: Material(
        color: c.surface,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(RzRadius.control),
          side: BorderSide(color: c.line),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            for (final UnitOption option in units)
              Flexible(
                child: ChoiceButton(
                  key: Key('unit-${option.unit.name}'),
                  label: unitText(tr, option.unit),
                  isChosen: option.unit == value,
                  onTap: () => onChoose(option.unit),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One of two or three that stand side by side.
class ChoiceButton extends StatelessWidget {
  const ChoiceButton({
    super.key,
    required this.label,
    required this.isChosen,
    required this.onTap,
  });

  final String label;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Semantics(
      button: true,
      selected: isChosen,
      child: Material(
        color: isChosen ? c.fg : Colors.transparent,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              child: Center(
                widthFactor: 1,
                heightFactor: 1,
                child: Text(
                  label,
                  textAlign: TextAlign.center,
                  style: RzType.body.copyWith(
                    color: isChosen ? c.surface : c.fg,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
