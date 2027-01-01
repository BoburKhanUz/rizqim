// The courier app's lib/src/shell/notice.dart, unchanged: step U moves both copies to rizqim_mobile (docs/PHASE8_PLAN.md section 7).
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

enum NoticeTone { info, warning, danger }

/// A coloured box with a sentence and, when there is something to do about it, a button.
class Notice extends StatelessWidget {
  const Notice({
    super.key,
    required this.text,
    this.tone = NoticeTone.info,
    this.actionKey,
    this.actionLabel,
    this.onAction,
    this.otherKey,
    this.otherLabel,
    this.onOther,
  });

  final String text;
  final NoticeTone tone;
  final Key? actionKey;
  final String? actionLabel;

  /// `null` with a label: the button is there but cannot be pressed now.
  final VoidCallback? onAction;

  /// Before the action.
  final Key? otherKey;
  final String? otherLabel;
  final VoidCallback? onOther;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final (Color back, Color front, IconData icon) = switch (tone) {
      NoticeTone.info => (c.infoSoft, c.infoSoftFg, Icons.info_outline),
      NoticeTone.warning => (
        c.warningSoft,
        c.warningSoftFg,
        Icons.warning_amber_rounded,
      ),
      NoticeTone.danger => (c.dangerSoft, c.dangerSoftFg, Icons.error_outline),
    };
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: back,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Icon(icon, color: front, size: 22),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      text,
                      style: RzType.body.copyWith(color: front),
                    ),
                  ),
                ],
              ),
              if (actionLabel != null)
                Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: Wrap(
                    alignment: WrapAlignment.end,
                    children: <Widget>[
                      for (final (Key? key, String label, VoidCallback? press)
                          in <(Key?, String, VoidCallback?)>[
                            if (otherLabel case final String other?)
                              (otherKey, other, onOther),
                            (actionKey, actionLabel!, onAction),
                          ])
                        TextButton(
                          key: key,
                          onPressed: press,
                          style: TextButton.styleFrom(
                            foregroundColor: front,
                            minimumSize: const Size(64, 48),
                            textStyle: RzType.headline,
                          ),
                          child: Text(label, textAlign: TextAlign.center),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
