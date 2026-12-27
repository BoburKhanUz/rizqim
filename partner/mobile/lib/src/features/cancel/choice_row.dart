import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// One answer of a list where one is chosen: the whole row is the button (the courier app's `ChoiceRow`).
class ChoiceRow extends StatelessWidget {
  const ChoiceRow({
    super.key,
    required this.text,
    this.note,
    required this.chosen,
    required this.onTap,
  });

  final String text;
  final String? note;
  final bool chosen;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: MergeSemantics(
        child: Semantics(
          inMutuallyExclusiveGroup: true,
          checked: chosen,
          child: Material(
            color: chosen ? c.brandSoft : c.surface2,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(RzRadius.card),
              side: BorderSide(
                color: chosen ? c.brand : Colors.transparent,
                width: 2,
              ),
            ),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onTap,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 52),
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 8,
                  ),
                  child: Row(
                    children: <Widget>[
                      Icon(
                        chosen
                            ? Icons.radio_button_checked
                            : Icons.radio_button_off,
                        color: chosen ? c.brandSoftFg : c.fgMuted,
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Text(
                              text,
                              style: RzType.headline.copyWith(
                                color: chosen ? c.brandSoftFg : c.fg,
                              ),
                            ),
                            if (note != null)
                              Text(
                                note!,
                                style: RzType.footnote.copyWith(
                                  color: chosen ? c.brandSoftFg : c.fgMuted,
                                ),
                              ),
                          ],
                        ),
                      ),
                    ],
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
