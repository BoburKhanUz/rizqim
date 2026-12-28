import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart' show SliverLayoutDimensions;
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import 'order_tile.dart';
import 'order_tile_layout.dart';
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

  /// Of the last build; and where every order of the list begins in it, the end of the last one at the end.
  OrderTileLayout? _layout;
  List<double> _tops = const <double>[0];

  List<double> _topsOf(OrderTileLayout layout, List<PartnerOrder> orders) {
    double at = 0;
    return <double>[
      0,
      for (final PartnerOrder o in orders) at += layout.extentOf(o),
    ];
  }

  @override
  void didUpdateWidget(OrderList old) {
    super.didUpdateWidget(old);
    _keepPlace(old.orders);
  }

  /// How high every tile is, is known without building it: the first one on the screen that is still there keeps its
  /// distance from the top.
  void _keepPlace(List<PartnerOrder> before) {
    final OrderTileLayout? layout = _layout;
    if (layout == null) return;
    final List<double> old = _tops;
    // Also when the list is under another page and is not laid out now: the next news is measured from these
    final List<double> tops = _tops = _topsOf(layout, widget.orders);
    if (!_scroll.hasClients) return;
    final ScrollPosition position = _scroll.position;
    if (!position.hasPixels || !position.hasViewportDimension) return;
    final Map<String, int> now = <String, int>{
      for (final (int i, PartnerOrder o) in widget.orders.indexed) o.uuid: i,
    };
    int first = 0;
    while (first < before.length && old[first + 1] <= position.pixels - _top) {
      first++;
    }
    double moved = 0;
    if (position.pixels > 0) {
      for (int i = first; i < before.length; i++) {
        final int? at = now[before[i].uuid];
        if (at == null) continue;
        moved = tops[at] - old[i];
        // Before the layout of this very frame: nothing is seen to jump
        if (moved != 0) position.correctBy(moved);
        break;
      }
    }
    final double end = position.pixels - moved + position.viewportDimension;
    for (int i = first; i < before.length && old[i] < end; i++) {
      final int? at = now[before[i].uuid];
      if (at == null || (tops[at] - old[i] - moved).abs() > 0.5) {
        _guard.close();
        return;
      }
    }
  }

  void _open(String uuid) {
    if (!_guard.isClosed) widget.onOpen(uuid);
  }

  static const double _top = 12;
  static const double _side = 16;

  @override
  void dispose() {
    _guard.dispose();
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) =>
        _list(context, box.maxWidth),
  );

  Widget _list(BuildContext context, double width) {
    final List<PartnerOrder> orders = widget.orders;
    final Map<String, int> index = <String, int>{
      for (final (int i, PartnerOrder o) in orders.indexed) o.uuid: i,
    };
    final bool showBranch =
        widget.data.session.branchId == null &&
        (widget.data.session.bootstrap?.branches.length ?? 0) > 1;
    final OrderTileLayout fresh = OrderTileLayout.of(
      context,
      width: width - 2 * _side,
      showBranch: showBranch,
    );
    // The same one keeps what it has measured
    final OrderTileLayout layout = _layout == fresh ? _layout! : fresh;
    _layout = layout;
    final List<double> tops = _tops = _topsOf(layout, orders);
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
              padding: const EdgeInsets.fromLTRB(_side, _top, _side, 0),
              sliver: SliverVariedExtentList(
                itemExtentBuilder: (int i, SliverLayoutDimensions _) =>
                    i < orders.length ? tops[i + 1] - tops[i] : null,
                delegate: SliverChildBuilderDelegate(
                  (BuildContext context, int i) {
                    final PartnerOrder o = orders[i];
                    return OrderTile(
                      key: Key('orders-tile-${o.uuid}'),
                      order: o,
                      clock: widget.data.clock,
                      layout: layout,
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
