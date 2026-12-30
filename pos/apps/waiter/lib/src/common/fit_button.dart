import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// [RzButton] whose label is not cut on a narrow phone or with large text: the icon goes first.
class FitButton extends StatelessWidget {
  const FitButton({
    super.key,
    required this.label,
    required this.onPressed,
    required this.icon,
    this.variant = RzButtonVariant.primary,
    this.loading = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData icon;
  final RzButtonVariant variant;
  final bool loading;

  // Side padding of a large RzButton; its icon and the gap after it
  static const double _padding = 48;
  static const double _icon = 28;

  /// Width the button needs to show the whole label.
  double minWidth(BuildContext context, {bool withIcon = false}) {
    final TextPainter painter = TextPainter(
      text: TextSpan(
        text: label,
        style: DefaultTextStyle.of(context).style.merge(RzType.headline),
      ),
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout();
    final double width = painter.width.ceilToDouble();
    painter.dispose();
    return width + _padding + (withIcon || loading ? _icon : 0);
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) => RzButton(
      label: label,
      icon: minWidth(context, withIcon: true) <= box.maxWidth ? icon : null,
      variant: variant,
      size: RzButtonSize.lg,
      loading: loading,
      fullWidth: true,
      onPressed: onPressed,
    ),
  );
}

/// Buttons side by side in equal parts; one under another when a label does not fit even without its icon.
class FitButtonRow extends StatelessWidget {
  const FitButtonRow({super.key, required this.buttons});

  final List<FitButton> buttons;

  static const double _gap = 8;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) {
      final double part =
          (box.maxWidth - _gap * (buttons.length - 1)) / buttons.length;
      final bool fits = buttons.every(
        (FitButton b) => b.minWidth(context) <= part,
      );
      return Flex(
        direction: fits ? Axis.horizontal : Axis.vertical,
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          for (final (int i, FitButton b) in buttons.indexed) ...<Widget>[
            if (i > 0) const SizedBox.square(dimension: _gap),
            if (fits) Expanded(child: b) else b,
          ],
        ],
      );
    },
  );
}
