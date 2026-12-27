import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// An order in a list. Every tile is exactly as high as [extentOf] says: a list of hundreds scrolls without measuring
/// them, and it can keep its place when orders come and go above.
class OrderTile extends StatelessWidget {
  const OrderTile({
    super.key,
    required this.order,
    required this.clock,
    required this.onTap,
    this.showBranch = false,
    this.accepting = false,
  });

  final PartnerOrder order;
  final ServerClock clock;
  final VoidCallback onTap;

  /// The person sees more than one branch.
  final bool showBranch;

  /// "Qabul" was pressed on this phone and has no answer yet.
  final bool accepting;

  static const double _margin = 8;
  static const double _padding = 12;
  static const double _gap = 5;

  static double _line(TextScaler scaler, TextStyle s) =>
      (scaler.scale(s.fontSize!) * s.height!).ceilToDouble();

  static double _chipLine(TextScaler scaler) =>
      _line(scaler, RzType.footnote) + 2 * OrderStatusChip.paddingV;

  static double _codeLine(TextScaler scaler) {
    final double code = _line(scaler, RzType.headline);
    final double chip = _chipLine(scaler);
    return code > chip ? code : chip;
  }

  static double extentOf(BuildContext context) {
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    return _margin +
        2 * _padding +
        3 * _gap +
        2 + // the border
        _codeLine(scaler) +
        _chipLine(scaler) +
        2 * _line(scaler, RzType.body);
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    final double body = _line(scaler, RzType.body);
    final String where = <String>[
      typeWord(tr, order),
      if (showBranch && order.branchName != null) order.branchName!,
    ].join(' · ');
    final Widget code = Text(
      order.shortCode,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: RzType.headline.copyWith(color: c.fg),
    );
    return Padding(
      padding: const EdgeInsets.only(bottom: _margin),
      child: MergeSemantics(
        child: Material(
          color: c.surface,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.card),
            side: BorderSide(color: order.isNew ? c.warning : c.line),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.all(_padding + 1),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: _gap,
                children: <Widget>[
                  SizedBox(
                    height: _codeLine(scaler),
                    child: Row(
                      children: <Widget>[
                        if (accepting) code else Expanded(child: code),
                        const SizedBox(width: 8),
                        if (accepting) const Spacer(),
                        if (accepting)
                          // The number is not the one that is cut short
                          Flexible(
                            child: OrderChip(
                              icon: Icons.sync,
                              text: tr.t('orders.accepting'),
                              background: c.infoSoft,
                              foreground: c.infoSoftFg,
                            ),
                          )
                        else
                          WaitChip(order: order, clock: clock),
                      ],
                    ),
                  ),
                  SizedBox(
                    height: _chipLine(scaler),
                    child: LayoutBuilder(
                      builder: (BuildContext context, BoxConstraints box) =>
                          Row(
                            children: <Widget>[
                              // The status is never the one that is cut short
                              ConstrainedBox(
                                constraints: BoxConstraints(
                                  maxWidth: box.maxWidth * 0.75,
                                ),
                                child: OrderStatusChip(order: order),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Text(
                                  where,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: RzType.footnote.copyWith(
                                    color: c.fgMuted,
                                  ),
                                ),
                              ),
                            ],
                          ),
                    ),
                  ),
                  SizedBox(
                    height: body,
                    child: Text(
                      itemsWord(order),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: RzType.body.copyWith(color: c.fg),
                    ),
                  ),
                  SizedBox(
                    height: body,
                    child: Row(
                      children: <Widget>[
                        Text(
                          moneyWord(tr, order.total),
                          maxLines: 1,
                          style: RzType.body.copyWith(
                            color: c.fg,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            // Paid or not comes first: on a small phone the
                            // end is cut
                            '${paymentStatusWord(tr, order)} · '
                            '${paymentMethodWord(tr, order)}',
                            maxLines: 1,
                            textAlign: TextAlign.end,
                            overflow: TextOverflow.ellipsis,
                            style: RzType.footnote.copyWith(
                              color: order.isPaid ? c.success : c.fgMuted,
                            ),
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
    );
  }
}
