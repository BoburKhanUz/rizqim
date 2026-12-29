import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_tile_layout.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// An order in a list. Every tile is exactly as high as its [OrderTileLayout.extentOf] says: a list of hundreds scrolls
/// without building them, and it can keep its place when orders come and go above.
class OrderTile extends StatelessWidget {
  const OrderTile({
    super.key,
    required this.order,
    required this.clock,
    required this.layout,
    required this.onTap,
    this.accepting = false,
  });

  final PartnerOrder order;
  final ServerClock clock;
  final OrderTileLayout layout;
  final VoidCallback onTap;

  /// "Qabul" was pressed on this phone and has no answer yet.
  final bool accepting;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final OrderTileLayout at = layout;
    final Widget code = Text(
      order.shortCode,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: RzType.headline.copyWith(color: c.fg),
    );
    final Widget chip = accepting
        ? OrderChip(
            icon: Icons.sync,
            text: tr.t('orders.accepting'),
            background: c.infoSoft,
            foreground: c.infoSoftFg,
          )
        : WaitChip(order: order, clock: clock);
    final Widget wait = ConstrainedBox(
      constraints: BoxConstraints(maxWidth: at.chipWidth),
      child: FittedBox(fit: BoxFit.scaleDown, child: chip),
    );
    final bool whereBelow = at.whereBelow(order);
    final Widget where = Text(
      at.where(order),
      maxLines: whereBelow ? 2 : 1,
      overflow: TextOverflow.ellipsis,
      style: RzType.footnote.copyWith(color: c.fgMuted),
    );
    final bool paymentBelow = at.paymentBelow(order);
    final Widget payment = Text(
      at.payment(order),
      maxLines: paymentBelow ? 2 : 1,
      textAlign: paymentBelow ? TextAlign.start : TextAlign.end,
      overflow: TextOverflow.ellipsis,
      style: RzType.footnote.copyWith(
        color: order.isPaid ? c.success : c.fgMuted,
      ),
    );
    final Widget sum = Text(
      at.sum(order),
      maxLines: 1,
      style: OrderTileLayout.sumStyle.copyWith(color: c.fg),
    );
    return Padding(
      padding: const EdgeInsets.only(bottom: OrderTileLayout.margin),
      child: MergeSemantics(
        child: Material(
          // Greyed: not the store's work until it is paid
          color: order.awaitsPayment ? c.surface2 : c.surface,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.card),
            side: BorderSide(color: order.isNew ? c.warning : c.line),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.all(
                OrderTileLayout.padding + OrderTileLayout.border,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: OrderTileLayout.gap,
                children: <Widget>[
                  SizedBox(
                    height: at.codeLine,
                    child: at.stacked
                        ? code
                        : Row(
                            children: <Widget>[
                              Expanded(child: code),
                              const SizedBox(width: OrderTileLayout.space),
                              wait,
                            ],
                          ),
                  ),
                  if (at.stacked)
                    SizedBox(
                      height: at.chipLine,
                      child: Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: wait,
                      ),
                    ),
                  SizedBox(
                    height: at.statusHeight(order),
                    child: Row(
                      children: <Widget>[
                        // The status is never the one that is cut short
                        ConstrainedBox(
                          constraints: BoxConstraints(
                            maxWidth: at.stacked ? at.inner : at.inner * 0.75,
                          ),
                          child: OrderStatusChip(
                            order: order,
                            maxLines: at.statusLines,
                          ),
                        ),
                        if (!whereBelow) ...<Widget>[
                          const SizedBox(width: OrderTileLayout.space),
                          Expanded(child: where),
                        ],
                      ],
                    ),
                  ),
                  if (whereBelow)
                    SizedBox(height: at.whereHeight(order), child: where),
                  if (laterPickupTileWord(tr, order) case final String later)
                    SizedBox(
                      height: at.laterHeight(order),
                      child: Text(
                        later,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: OrderTileLayout.laterStyle.copyWith(
                          color: c.infoSoftFg,
                        ),
                      ),
                    ),
                  SizedBox(
                    height: at.itemsLine,
                    child: Text(
                      itemsWord(order),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: RzType.body.copyWith(color: c.fg),
                    ),
                  ),
                  SizedBox(
                    height: at.itemsLine,
                    child: paymentBelow
                        // One wider than the screen is drawn smaller
                        ? FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: AlignmentDirectional.centerStart,
                            child: sum,
                          )
                        : Row(
                            children: <Widget>[
                              sum,
                              const SizedBox(width: OrderTileLayout.space),
                              Expanded(child: payment),
                            ],
                          ),
                  ),
                  if (paymentBelow)
                    SizedBox(height: at.paymentHeight(order), child: payment),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
