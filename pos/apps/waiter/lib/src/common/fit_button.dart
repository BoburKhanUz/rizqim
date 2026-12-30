import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// Buttons side by side in equal parts; one under another when a label does not fit even without its icon.
class FitButtonRow extends StatelessWidget {
  const FitButtonRow({super.key, required this.buttons});

  /// With `fullWidth`: each fills its part.
  final List<RzButton> buttons;

  static const double _gap = 8;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) {
      final double part =
          (box.maxWidth - _gap * (buttons.length - 1)) / buttons.length;
      final bool fits = buttons.every(
        (RzButton b) => b.minWidth(context) <= part,
      );
      return Flex(
        direction: fits ? Axis.horizontal : Axis.vertical,
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          for (final (int i, RzButton b) in buttons.indexed) ...<Widget>[
            if (i > 0) const SizedBox.square(dimension: _gap),
            if (fits) Expanded(child: b) else b,
          ],
        ],
      );
    },
  );
}
