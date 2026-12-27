import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import 'order_tile.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// A list of orders that stays where the person reads it: when live news adds or takes away orders above, the ones on
/// the screen do not move. At the very top it shows what is new; a press at the very moment another order comes under
/// the finger opens nothing.
class OrderList extends StatefulWidget {
  const OrderList({
    super.key,
    required this.orders,
    required this.data,
    required this.onOpen,
    required this.onRefresh,
    this.empty,
    this.footer,
  });

  final List<PartnerOrder> orders;
  final PartnerData data;
  final void Function(String uuid) onOpen;
  final Future<void> Function() onRefresh;

  /// Shown instead of an empty list.
  final Widget? empty;

  /// Under the last order ("show more").
  final Widget? footer;

  @override
  State<OrderList> createState() => _OrderListState();
}

class _OrderListState extends State<OrderList> {
  final ScrollController _scroll = ScrollController();
  final PressGuard _guard = PressGuard();
  double _extent = 0;

  @override
  void didUpdateWidget(OrderList old) {
    super.didUpdateWidget(old);
    _keepPlace(old.orders);
  }

  /// Every tile is [_extent] high, so the place of an order is its number: the first one on the screen that is still
  /// there keeps its distance from the top.
  void _keepPlace(List<PartnerOrder> before) {
    if (!_scroll.hasClients || _extent <= 0) return;
    final ScrollPosition position = _scroll.position;
    if (!position.hasPixels || !position.hasViewportDimension) return;
    final Map<String, int> now = <String, int>{
      for (final (int i, PartnerOrder o) in widget.orders.indexed) o.uuid: i,
    };
    final int first = ((position.pixels - _top) / _extent).floor().clamp(
      0,
      before.length,
    );
    int moved = 0;
    if (position.pixels > 0) {
      for (int i = first; i < before.length; i++) {
        final int? at = now[before[i].uuid];
        if (at == null) continue;
        moved = at - i;
        // Before the layout of this very frame: nothing is seen to jump
        if (moved != 0) position.correctBy(moved * _extent);
        break;
      }
    }
    final int seen = (position.viewportDimension / _extent).ceil() + 1;
    for (int i = first; i < before.length && i < first + seen; i++) {
      final int place = i + moved;
      if (place >= widget.orders.length ||
          widget.orders[place].uuid != before[i].uuid) {
        _guard.close();
        return;
      }
    }
  }

  void _open(String uuid) {
    if (!_guard.isClosed) widget.onOpen(uuid);
  }

  static const double _top = 12;

  @override
  void dispose() {
    _guard.dispose();
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    _extent = OrderTile.extentOf(context);
    final List<PartnerOrder> orders = widget.orders;
    final Map<String, int> index = <String, int>{
      for (final (int i, PartnerOrder o) in orders.indexed) o.uuid: i,
    };
    final bool showBranch =
        widget.data.session.branchId == null &&
        (widget.data.session.bootstrap?.branches.length ?? 0) > 1;
    return RefreshIndicator(
      onRefresh: widget.onRefresh,
      semanticsLabel: context.tr.t('orders.loading'),
      child: CustomScrollView(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: <Widget>[
          if (orders.isEmpty && widget.empty != null)
            SliverFillRemaining(hasScrollBody: false, child: widget.empty)
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, _top, 16, 0),
              sliver: SliverFixedExtentList(
                itemExtent: _extent,
                delegate: SliverChildBuilderDelegate(
                  (BuildContext context, int i) {
                    final PartnerOrder o = orders[i];
                    return OrderTile(
                      key: Key('orders-tile-${o.uuid}'),
                      order: o,
                      clock: widget.data.clock,
                      showBranch: showBranch,
                      accepting: widget.data.orders.accepting(o.uuid) != null,
                      onTap: () => _open(o.uuid),
                    );
                  },
                  childCount: orders.length,
                  findChildIndexCallback: (Key key) =>
                      index[(key as ValueKey<String>).value.substring(
                        'orders-tile-'.length,
                      )],
                ),
              ),
            ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
              child: widget.footer,
            ),
          ),
        ],
      ),
    );
  }
}

/// The end of a list the server gives in pages: more, still loading, or why not.
class PageFooter extends StatelessWidget {
  const PageFooter({
    super.key,
    required this.hasMore,
    required this.loading,
    required this.problem,
    required this.onMore,
  });

  final bool hasMore;
  final bool loading;
  final PartnerException? problem;
  final VoidCallback onMore;

  @override
  Widget build(BuildContext context) {
    final PartnerException? e = problem;
    if (e != null) {
      return OrderNotice(
        tone: NoticeTone.warning,
        text: readErrorText(context.tr, e),
        actionLabel: context.tr.t('common.retry'),
        onAction: onMore,
      );
    }
    if (!hasMore) return const SizedBox.shrink();
    return BusyButton(
      key: const Key('orders-more'),
      label: context.tr.t('orders.more'),
      outlined: true,
      busy: loading,
      onPressed: onMore,
    );
  }
}
