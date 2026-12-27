import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'history_view.dart';
import 'order_list.dart';
import 'order_news.dart';
import 'order_widgets.dart';
import 'order_words.dart';

enum OrdersTab { fresh, active, history }

/// The orders of the store: the new ones (the longest waiting first), those in work, and today's. A section of the
/// shell: the title bar and the bottom bar are the shell's.
class OrdersPage extends StatefulWidget {
  const OrdersPage({
    super.key,
    required this.data,
    required this.onOpen,
    required this.onSearch,
  });

  final PartnerData data;
  final void Function(String uuid) onOpen;
  final VoidCallback onSearch;

  @override
  State<OrdersPage> createState() => _OrdersPageState();
}

class _OrdersPageState extends State<OrdersPage> {
  late final List<StreamSubscription<void>> _subs;

  /// `null`: nothing was read yet. Set once, then only the person changes it: a new order never takes the screen away
  /// from somebody who reads another list.
  OrdersTab? _tab;
  bool _historyOpened = false;
  bool _telling = false;

  /// The lines over the lists that were shown last: another one pushes the orders away from under the finger.
  int? _lines;
  final PressGuard _guard = PressGuard();

  OrdersRepository get _orders => widget.data.orders;
  OrderNews get _news => OrderNews.of(widget.data);

  @override
  void initState() {
    super.initState();
    _subs = <StreamSubscription<void>>[
      _orders.changes.listen((_) => _changed()),
      widget.data.session.changes.listen((_) => _changed()),
    ];
    _news.addListener(_tell);
    _look();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Also when the screen on top was closed: the route tells its page
    ModalRoute.isCurrentOf(context);
    _tell();
  }

  @override
  void dispose() {
    _news.removeListener(_tell);
    _guard.dispose();
    for (final StreamSubscription<void> s in _subs) {
      unawaited(s.cancel());
    }
    super.dispose();
  }

  void _changed() {
    if (mounted) setState(_look);
  }

  void _look() {
    if (_tab == null && _orders.loaded) {
      _tab = _orders.newOrders.isEmpty && _orders.active.isNotEmpty
          ? OrdersTab.active
          : OrdersTab.fresh;
    }
  }

  /// Somebody who left the order before the answer came reads it here, once. With another screen on top it waits: a
  /// message there would lie over that order's buttons and be read as if it were about it.
  void _tell() {
    if (_telling || _news.isEmpty) return;
    _telling = true;
    WidgetsBinding.instance
      ..addPostFrameCallback((_) {
        _telling = false;
        if (!mounted || !(ModalRoute.isCurrentOf(context) ?? true)) return;
        final List<OrderNote> notes = _news.take();
        if (notes.isEmpty) return;
        final AppL10n tr = context.tr;
        ScaffoldMessenger.maybeOf(context)?.showSnackBar(
          SnackBar(
            duration: Duration(seconds: 4 + 4 * notes.length),
            content: Text(
              <String>[
                for (final OrderNote n in notes)
                  tr.t('orders.result', <String, Object?>{
                    'code': n.code,
                    'text': n.text(tr),
                  }),
              ].join('\n'),
            ),
          ),
        );
      })
      ..ensureVisualUpdate();
  }

  void _open(String uuid) {
    if (!_guard.isClosed) widget.onOpen(uuid);
  }

  /// The orders the chosen branch hides are one press away.
  void _showAllBranches() {
    widget.data.session.selectBranch(null);
    _show(OrdersTab.fresh);
  }

  void _show(OrdersTab tab) => setState(() {
    _tab = tab;
    if (tab == OrdersTab.history) _historyOpened = true;
  });

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerData data = widget.data;
    if (data.session.bootstrap != null &&
        !data.session.can(PartnerPermission.ordersView)) {
      return Center(
        child: SingleChildScrollView(
          child: EmptyState(
            icon: Icons.lock_outline,
            title: tr.t('orders.noRights'),
            message: tr.t('orders.noRights.text'),
          ),
        ),
      );
    }
    final PartnerException? problem = _orders.problem;
    final OrdersTab? tab = _tab;
    if (tab == null) {
      return problem == null
          ? const LoadingPanel()
          : ReadFailedPanel(
              problem: problem,
              onRetry: () => unawaited(data.refresh()),
            );
    }
    final List<PartnerOrder> fresh = _orders.newOrders;
    final int elsewhere = _orders.newElsewhere.length;
    final List<PartnerOrder> active = <PartnerOrder>[
      for (final PartnerOrder o in _orders.active)
        if (!o.isNew) o,
    ];
    // The shell says it when the whole app has no answer
    final bool stale = problem != null && data.session.problem == null;
    final bool newBar = fresh.isNotEmpty && tab != OrdersTab.fresh;
    final int lines =
        (stale ? 1 : 0) + (newBar ? 1 : 0) + (elsewhere > 0 ? 1 : 0);
    if (_lines != null && _lines != lines) _guard.close();
    _lines = lines;
    return Column(
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 8, 4),
          child: Row(
            children: <Widget>[
              Expanded(
                child: _Tabs(
                  chosen: tab,
                  fresh: fresh.length,
                  active: active.length,
                  onChosen: _show,
                ),
              ),
              IconButton(
                key: const Key('orders-search'),
                tooltip: tr.t('orders.search'),
                onPressed: widget.onSearch,
                icon: const Icon(Icons.search),
              ),
            ],
          ),
        ),
        if (stale)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
            child: OrderNotice(
              key: const Key('orders-stale'),
              tone: NoticeTone.warning,
              text: tr.t('orders.stale'),
              actionLabel: tr.t('common.retry'),
              onAction: () => unawaited(data.refresh()),
            ),
          ),
        if (newBar)
          _NewBar(
            orders: fresh,
            clock: data.clock,
            onTap: () => _show(OrdersTab.fresh),
          ),
        if (elsewhere > 0)
          _Bar(
            key: const Key('orders-elsewhere-bar'),
            onTap: _showAllBranches,
            label: tr.t('orders.elsewhereBar', <String, Object?>{
              'n': elsewhere,
            }),
          ),
        Expanded(
          child: IndexedStack(
            index: tab.index,
            children: <Widget>[
              OrderList(
                key: const Key('orders-list-new'),
                orders: fresh,
                data: data,
                onOpen: _open,
                onRefresh: data.refresh,
                empty: EmptyState(
                  icon: Icons.notifications_none,
                  // Not "none": they are only not here
                  title: tr.t(
                    elsewhere > 0 ? 'orders.empty.newHere' : 'orders.empty.new',
                  ),
                  message: elsewhere > 0 ? null : tr.t('orders.empty.new.text'),
                  actionLabel: active.isEmpty
                      ? null
                      : tr.t('orders.empty.showActive', <String, Object?>{
                          'n': active.length,
                        }),
                  onAction: () => _show(OrdersTab.active),
                ),
              ),
              OrderList(
                key: const Key('orders-list-active'),
                orders: active,
                data: data,
                onOpen: _open,
                onRefresh: data.refresh,
                empty: EmptyState(
                  icon: Icons.soup_kitchen_outlined,
                  title: tr.t('orders.empty.active'),
                  message: tr.t('orders.empty.active.text'),
                ),
              ),
              if (_historyOpened)
                HistoryView(data: data, onOpen: _open)
              else
                const SizedBox.shrink(),
            ],
          ),
        ),
      ],
    );
  }
}

class _Tabs extends StatelessWidget {
  const _Tabs({
    required this.chosen,
    required this.fresh,
    required this.active,
    required this.onChosen,
  });

  final OrdersTab chosen;
  final int fresh;
  final int active;
  final void Function(OrdersTab) onChosen;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Row(
      spacing: 6,
      children: <Widget>[
        for (final (OrdersTab tab, String name, int? count, String key)
            in <(OrdersTab, String, int?, String)>[
              (OrdersTab.fresh, tr.t('orders.tab.new'), fresh, 'new'),
              (OrdersTab.active, tr.t('orders.tab.active'), active, 'active'),
              (OrdersTab.history, tr.t('orders.tab.history'), null, 'history'),
            ])
          Expanded(
            child: _Tab(
              key: Key('orders-tab-$key'),
              name: name,
              count: count,
              urgent: tab == OrdersTab.fresh && fresh > 0,
              chosen: tab == chosen,
              onTap: () => onChosen(tab),
            ),
          ),
      ],
    );
  }
}

class _Tab extends StatelessWidget {
  const _Tab({
    super.key,
    required this.name,
    required this.count,
    required this.urgent,
    required this.chosen,
    required this.onTap,
  });

  final String name;
  final int? count;
  final bool urgent;
  final bool chosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Color fg = chosen ? c.brandSoftFg : c.fg;
    return MergeSemantics(
      child: Semantics(
        button: true,
        selected: chosen,
        child: Material(
          color: chosen ? c.brandSoft : c.surface2,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.control),
            side: BorderSide(
              color: chosen ? c.brand : Colors.transparent,
              width: 1.5,
            ),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 6),
                child: Center(
                  // A long word with a big number still fits its third of a small phone
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: <Widget>[
                        Text(
                          name,
                          maxLines: 1,
                          style: RzType.body.copyWith(
                            color: fg,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        if ((count ?? 0) > 0) ...<Widget>[
                          const SizedBox(width: 6),
                          DecoratedBox(
                            decoration: BoxDecoration(
                              color: urgent ? c.danger : c.surface,
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: Padding(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 7,
                                vertical: 2,
                              ),
                              child: Text(
                                '$count',
                                style: RzType.footnote.copyWith(
                                  color: urgent ? c.onDanger : c.fg,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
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

/// New orders wait while the person reads another list: how many, and how long the first one has waited.
class _NewBar extends StatelessWidget {
  const _NewBar({
    required this.orders,
    required this.clock,
    required this.onTap,
  });

  final List<PartnerOrder> orders;
  final ServerClock clock;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final Map<String, Object?> n = <String, Object?>{'n': orders.length};
    return _Bar(
      key: const Key('orders-new-bar'),
      onTap: onTap,
      // Heard when another order comes, not each time the clock goes on
      label: tr.t('orders.newBar.count', n),
      child: TimeBuilder<String>(
        value: () => spanWord(
          tr,
          clock.now().difference(orders.first.createdAt ?? clock.now()),
        ),
        builder: (BuildContext context, String waited) => Text(
          tr.t('orders.newBar', <String, Object?>{...n, 'time': waited}),
        ),
      ),
    );
  }
}

/// A line over the lists that leads to new orders; a screen reader says it when it appears and when it changes.
class _Bar extends StatelessWidget {
  const _Bar({super.key, required this.onTap, required this.label, this.child});

  final VoidCallback onTap;

  /// What a screen reader says, and what is shown when there is no [child].
  final String label;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
      child: Semantics(
        liveRegion: true,
        button: true,
        label: label,
        onTap: onTap,
        excludeSemantics: true,
        child: Material(
          color: c.warningSoft,
          borderRadius: BorderRadius.circular(RzRadius.card),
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
                    Icon(Icons.notifications_active, color: c.warningSoftFg),
                    const SizedBox(width: 12),
                    Expanded(
                      child: DefaultTextStyle.merge(
                        style: RzType.body.copyWith(
                          color: c.warningSoftFg,
                          fontWeight: FontWeight.w700,
                        ),
                        child: child ?? Text(label),
                      ),
                    ),
                    Icon(Icons.chevron_right, color: c.warningSoftFg),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
