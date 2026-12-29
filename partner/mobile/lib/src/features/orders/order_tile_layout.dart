import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// Where everything stands in the tiles of one list, and so how high each of them is before it is built. What does not
/// fit next to its neighbour goes on a line of its own; nothing here depends on the time, which goes on by itself.
@immutable
class OrderTileLayout {
  OrderTileLayout._({
    required this.width,
    required this.showBranch,
    required this._tr,
    required this._scaler,
    required this._base,
    required this._bold,
  });

  /// [width]: of the list, without the padding around it.
  factory OrderTileLayout.of(
    BuildContext context, {
    required double width,
    required bool showBranch,
  }) => OrderTileLayout._(
    width: width,
    showBranch: showBranch,
    tr: context.tr,
    scaler: MediaQuery.textScalerOf(context),
    base: Theme.of(context).textTheme.bodyMedium!,
    bold: MediaQuery.boldTextOf(context),
  );

  final double width;

  /// The person sees more than one branch.
  final bool showBranch;
  final AppL10n _tr;
  final TextScaler _scaler;
  final TextStyle _base;
  final bool _bold;

  static const double margin = 8;
  static const double padding = 12;
  static const double border = 1;
  static const double gap = 5;

  /// Between two things on one line.
  static const double space = 8;

  static const TextStyle sumStyle = TextStyle(
    fontSize: 15,
    height: 20 / 15,
    fontWeight: FontWeight.w700,
  );

  final Map<(String, TextStyle, double, int), Size> _sizes =
      <(String, TextStyle, double, int), Size>{};

  /// Of a text as a `Text` in the tile draws it.
  Size _size(
    String text,
    TextStyle style, {
    double maxWidth = double.infinity,
    int maxLines = 1,
  }) => _sizes[(text, style, maxWidth, maxLines)] ??= () {
    final TextStyle drawn = _base.merge(style);
    final TextPainter painter = TextPainter(
      text: TextSpan(
        text: text,
        style: _bold ? drawn.copyWith(fontWeight: FontWeight.bold) : drawn,
      ),
      textDirection: TextDirection.ltr,
      textScaler: _scaler,
      maxLines: maxLines,
      ellipsis: '…',
    )..layout(maxWidth: maxWidth);
    final Size size = Size(
      painter.width.ceilToDouble(),
      painter.height.ceilToDouble(),
    );
    painter.dispose();
    return size;
  }();

  /// Between the paddings.
  late final double inner = width - 2 * (padding + border);

  late final double _line = _size('0', RzType.body).height;
  late final double chipLine =
      _size('0', RzType.footnote).height + 2 * OrderStatusChip.paddingV;

  /// No number of an order is wider.
  late final double _code = _size('ORD-DDDDDD', RzType.headline).width;

  /// The number and how long the order waits do not fit on one line: every line of the tile is for one thing.
  late final bool stacked =
      _code +
          space +
          OrderChip.chrome +
          _size(
            spanWord(_tr, const Duration(minutes: 59)),
            RzType.footnote,
          ).width >
      inner;

  late final double codeLine = stacked
      ? _size('0', RzType.headline).height
      : <double>[
          _size('0', RzType.headline).height,
          chipLine,
        ].reduce((double a, double b) => a > b ? a : b);

  /// What the chip next to the number may take: a wait of many hours is drawn smaller, the number is never cut.
  late final double chipWidth = stacked ? inner : inner - space - _code;

  String where(PartnerOrder o) => <String>[
    typeWord(_tr, o),
    if (showBranch && o.branchName != null) o.branchName!,
  ].join(' · ');

  String sum(PartnerOrder o) => moneyWord(_tr, o.total);

  /// Paid or not comes first.
  String payment(PartnerOrder o) =>
      '${paymentStatusWord(_tr, o)} · ${paymentMethodWord(_tr, o)}';

  double get itemsLine => _line;

  Size _status(PartnerOrder o) => _size(
    orderStatusWord(_tr, o),
    RzType.footnote,
    maxWidth: inner - OrderChip.chrome,
    maxLines: statusLines,
  );

  int get statusLines => stacked ? 2 : 1;

  double statusHeight(PartnerOrder o) =>
      stacked ? _status(o).height + 2 * OrderStatusChip.paddingV : chipLine;

  /// The type and the branch are under the status.
  bool whereBelow(PartnerOrder o) =>
      stacked &&
      _status(o).width +
              OrderChip.chrome +
              space +
              _size(where(o), RzType.footnote).width >
          inner;

  double whereHeight(PartnerOrder o) =>
      _size(where(o), RzType.footnote, maxWidth: inner, maxLines: 2).height;

  /// How it is paid is under the sum.
  bool paymentBelow(PartnerOrder o) =>
      _size(sum(o), sumStyle).width +
          space +
          _size(payment(o), RzType.footnote).width >
      inner;

  double paymentHeight(PartnerOrder o) =>
      _size(payment(o), RzType.footnote, maxWidth: inner, maxLines: 2).height;

  /// For when a later pickup is, under the type.
  double laterHeight(PartnerOrder o) => switch (laterPickupTileWord(_tr, o)) {
    null => 0,
    final String word => _size(
      word,
      laterStyle,
      maxWidth: inner,
      maxLines: 2,
    ).height,
  };

  static final TextStyle laterStyle = RzType.footnote.copyWith(
    fontWeight: FontWeight.w700,
  );

  /// The whole tile with the space under it.
  double extentOf(PartnerOrder o) {
    final List<double> lines = <double>[
      codeLine,
      if (stacked) chipLine,
      statusHeight(o),
      if (whereBelow(o)) whereHeight(o),
      if (o.pickup != null) laterHeight(o),
      itemsLine,
      _line,
      if (paymentBelow(o)) paymentHeight(o),
    ];
    return margin +
        2 * (padding + border) +
        (lines.length - 1) * gap +
        lines.reduce((double a, double b) => a + b);
  }

  @override
  bool operator ==(Object other) =>
      other is OrderTileLayout &&
      other.width == width &&
      other.showBranch == showBranch &&
      other._tr.language == _tr.language &&
      other._scaler == _scaler &&
      other._base == _base &&
      other._bold == _bold;

  @override
  int get hashCode =>
      Object.hash(width, showBranch, _tr.language, _scaler, _base, _bold);
}
