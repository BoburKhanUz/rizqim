import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';

import '../theme/rz_colors.dart';
import '../theme/rz_theme.dart';

/// [RzButton] ko'rinishi (docs/DESIGN.md, "Button").
enum RzButtonVariant {
  /// Ekran yoki kartochkaning bitta asosiy amali.
  primary,

  /// Boshqa amallar.
  secondary,

  /// Past urg'u.
  ghost,

  /// O'chirish, rad etish.
  danger,

  /// Ijobiy holat o'zgarishi ("Tayyor").
  success,
}

enum RzButtonSize {
  /// 44px
  md(RzTouch.min),

  /// 52px: POS va planshetda asosiy tugmalar
  lg(RzTouch.large);

  const RzButtonSize(this.height);
  final double height;
}

/// Rizqim tugmasi: balandligi kamida 44px, `loading` paytida bosilmaydi va kenglik o'zgarmaydi. Yorliq ikonka bilan
/// sig'masa, avval ikonka tushib qoladi, keyingina yorliq qisqaradi.
class RzButton extends StatelessWidget {
  const RzButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.variant = RzButtonVariant.primary,
    this.size = RzButtonSize.md,
    this.icon,
    this.loading = false,
    this.fullWidth = false,
  });

  final String label;

  /// `null` bo'lsa tugma o'chirilgan.
  final VoidCallback? onPressed;
  final RzButtonVariant variant;
  final RzButtonSize size;
  final IconData? icon;

  /// Amal bajarilmoqda: aylana ko'rsatiladi, bosish e'tiborsiz.
  final bool loading;
  final bool fullWidth;

  double get _sidePadding => size == RzButtonSize.lg ? 24 : 18;
  TextStyle get _textStyle =>
      size == RzButtonSize.lg ? RzType.headline : RzType.body;

  /// Width that shows the whole label (the icon may be dropped, the spinner not): for a row that puts its buttons one
  /// under another when they do not fit.
  double minWidth(BuildContext context) {
    final TextPainter painter = TextPainter(
      text: TextSpan(
        text: label,
        // As Text draws it for a phone set to bold text
        style: MediaQuery.boldTextOf(context)
            ? _textStyle.copyWith(fontWeight: FontWeight.bold)
            : _textStyle,
      ),
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout();
    final double width = painter.width.ceilToDouble();
    painter.dispose();
    return width + 2 * _sidePadding + (loading ? 18 + _iconGap : 0);
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final (Color bg, Color fg, BorderSide? side) = switch (variant) {
      RzButtonVariant.primary => (c.brand, c.onBrand, null),
      RzButtonVariant.secondary => (
        Color.alphaBlend(c.surface2, c.surface),
        c.fg,
        // The fill is nearly the page's colour: the edge makes it a button
        BorderSide(color: c.line),
      ),
      RzButtonVariant.ghost => (Colors.transparent, c.brandSoftFg, null),
      RzButtonVariant.danger => (c.danger, c.onDanger, null),
      RzButtonVariant.success => (c.success, c.onSuccess, null),
    };
    final bool enabled = onPressed != null && !loading;

    final Widget text = Text(
      label,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    );
    final Widget content = loading || icon != null
        ? _IconLabel(
            // The spinner says that the press was taken: it stays
            keepIcon: loading,
            icon: loading
                ? SizedBox.square(
                    dimension: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.5,
                      color: fg,
                    ),
                  )
                : Icon(icon, size: 20),
            label: text,
          )
        : text;

    final ButtonStyle style = FilledButton.styleFrom(
      backgroundColor: bg,
      foregroundColor: fg,
      disabledBackgroundColor: variant == RzButtonVariant.ghost
          ? Colors.transparent
          : c.fgSubtle.withValues(alpha: 0.25),
      disabledForegroundColor: c.fgSubtle,
      minimumSize: Size(RzTouch.min, size.height),
      padding: EdgeInsets.symmetric(horizontal: _sidePadding),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(RzRadius.card),
        // A disabled button is a darker grey: no edge needed
        side: (onPressed != null || loading ? side : null) ?? BorderSide.none,
      ),
      textStyle: _textStyle,
      tapTargetSize: MaterialTapTargetSize.padded,
    );

    final Widget button = FilledButton(
      // loading paytida ham tugma "o'chirilgan" ko'rinmaydi, faqat bosilmaydi
      onPressed: enabled ? onPressed : (loading ? () {} : null),
      style: loading
          ? style.copyWith(
              overlayColor: const WidgetStatePropertyAll<Color>(
                Colors.transparent,
              ),
            )
          : style,
      child: content,
    );
    return Semantics(
      button: true,
      enabled: enabled,
      label: label,
      excludeSemantics: true,
      child: fullWidth
          ? SizedBox(width: double.infinity, child: button)
          : button,
    );
  }
}

const double _iconGap = 8;

enum _Part { icon, label }

/// Icon and label in a row. When the whole label does not fit beside the icon, the icon is not drawn and the label gets
/// its place. A render object and not a LayoutBuilder: buttons live in dialogs, which measure their children.
class _IconLabel extends SlottedMultiChildRenderObjectWidget<_Part, RenderBox> {
  const _IconLabel({
    required this.icon,
    required this.label,
    required this.keepIcon,
  });

  final Widget icon;
  final Widget label;
  final bool keepIcon;

  @override
  Iterable<_Part> get slots => _Part.values;

  @override
  Widget childForSlot(_Part slot) => switch (slot) {
    _Part.icon => icon,
    _Part.label => label,
  };

  @override
  _RenderIconLabel createRenderObject(BuildContext context) =>
      _RenderIconLabel(keepIcon, Directionality.of(context));

  @override
  void updateRenderObject(BuildContext context, _RenderIconLabel renderObject) {
    renderObject
      ..keepIcon = keepIcon
      ..direction = Directionality.of(context);
  }
}

class _RenderIconLabel extends RenderBox
    with SlottedContainerRenderObjectMixin<_Part, RenderBox> {
  _RenderIconLabel(this._keepIcon, this._direction);

  bool _keepIcon;
  set keepIcon(bool value) {
    if (value == _keepIcon) return;
    _keepIcon = value;
    markNeedsLayout();
  }

  TextDirection _direction;
  set direction(TextDirection value) {
    if (value == _direction) return;
    _direction = value;
    markNeedsLayout();
  }

  bool _showIcon = true;

  RenderBox get _icon => childForSlot(_Part.icon)!;
  RenderBox get _label => childForSlot(_Part.label)!;

  /// Room the icon takes from the label: 0 when it is dropped.
  double _iconRoom(BoxConstraints box) {
    final double room = _icon.getDryLayout(box.loosen()).width + _iconGap;
    final double label = _label.getMaxIntrinsicWidth(double.infinity);
    return _keepIcon || room + label <= box.maxWidth ? room : 0;
  }

  /// Without the icon the button keeps the width it had with it: all there is.
  double _width(BoxConstraints box, double room, double label) =>
      room == 0 ? box.maxWidth : room + label;

  BoxConstraints _labelBox(BoxConstraints box, double room) => BoxConstraints(
    maxWidth: math.max(0, box.maxWidth - room),
    maxHeight: box.maxHeight,
  );

  @override
  Size computeDryLayout(BoxConstraints constraints) {
    final double room = _iconRoom(constraints);
    final Size label = _label.getDryLayout(_labelBox(constraints, room));
    final double icon = room == 0
        ? 0
        : _icon.getDryLayout(constraints.loosen()).height;
    return constraints.constrain(
      Size(
        _width(constraints, room, label.width),
        math.max(icon, label.height),
      ),
    );
  }

  @override
  void performLayout() {
    final double room = _iconRoom(constraints);
    _showIcon = room > 0;
    _icon.layout(
      _showIcon ? constraints.loosen() : BoxConstraints.tight(Size.zero),
      parentUsesSize: true,
    );
    _label.layout(_labelBox(constraints, room), parentUsesSize: true);
    size = constraints.constrain(
      Size(
        _width(constraints, room, _label.size.width),
        math.max(_icon.size.height, _label.size.height),
      ),
    );
    final bool ltr = _direction == TextDirection.ltr;
    _place(_icon, ltr ? 0 : size.width - _icon.size.width);
    final double middle = (size.width - _label.size.width) / 2;
    _place(
      _label,
      !_showIcon
          ? middle
          : ltr
          ? room
          : 0,
    );
  }

  void _place(RenderBox child, double left) =>
      (child.parentData! as BoxParentData).offset = Offset(
        left,
        (size.height - child.size.height) / 2,
      );

  @override
  double computeMinIntrinsicWidth(double height) =>
      _icon.getMinIntrinsicWidth(height) +
      _iconGap +
      _label.getMinIntrinsicWidth(height);

  @override
  double computeMaxIntrinsicWidth(double height) =>
      _icon.getMaxIntrinsicWidth(height) +
      _iconGap +
      _label.getMaxIntrinsicWidth(height);

  @override
  double computeMinIntrinsicHeight(double width) =>
      getDryLayout(BoxConstraints(maxWidth: width)).height;

  @override
  double computeMaxIntrinsicHeight(double width) =>
      computeMinIntrinsicHeight(width);

  @override
  double? computeDistanceToActualBaseline(TextBaseline baseline) {
    final double? label = _label.getDistanceToActualBaseline(baseline);
    final double top = (_label.parentData! as BoxParentData).offset.dy;
    return label == null ? null : label + top;
  }

  @override
  double? computeDryBaseline(
    BoxConstraints constraints,
    TextBaseline baseline,
  ) {
    final BoxConstraints box = _labelBox(constraints, _iconRoom(constraints));
    final double? label = _label.getDryBaseline(box, baseline);
    if (label == null) return null;
    final double height = getDryLayout(constraints).height;
    return label + (height - _label.getDryLayout(box).height) / 2;
  }

  Iterable<RenderBox> get _shown => <RenderBox>[if (_showIcon) _icon, _label];

  @override
  void paint(PaintingContext context, Offset offset) {
    for (final RenderBox child in _shown) {
      context.paintChild(
        child,
        offset + (child.parentData! as BoxParentData).offset,
      );
    }
  }

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) {
    for (final RenderBox child in _shown) {
      if (result.addWithPaintOffset(
        offset: (child.parentData! as BoxParentData).offset,
        position: position,
        hitTest: (BoxHitTestResult result, Offset at) =>
            child.hitTest(result, position: at),
      )) {
        return true;
      }
    }
    return false;
  }
}
