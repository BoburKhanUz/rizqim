import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_list.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// Everything that came today (the day of Tashkent by the server's clock), the finished orders too. The data layer
/// keeps no history, so it is read here: when opened, when pulled, and when an order leaves the open ones. While another
/// tab is shown nothing is read; what was missed is made up for on the way back.
class HistoryView extends StatefulWidget {
  const HistoryView({super.key, required this.data, required this.onOpen});

  final PartnerData data;
  final void Function(String uuid) onOpen;

  @override
  State<HistoryView> createState() => _HistoryViewState();
}

class _HistoryViewState extends State<HistoryView> {
  late final StreamSubscription<void> _sub;
  final Map<String, PartnerOrder> _rows = <String, PartnerOrder>{};
  Set<String> _open = <String>{};
  DateTime? _day;
  int? _branch;
  String? _cursor;
  bool _loaded = false;

  /// One request after another: two of them would take each other's cursor.
  bool _busy = false;

  /// Something changed since the last read that was answered.
  bool _due = true;

  /// "Show more" was pressed and is not answered yet.
  bool _more = false;
  bool _seen = false;
  PartnerException? _problem;

  OrdersRepository get _orders => widget.data.orders;

  @override
  void initState() {
    super.initState();
    _open = _openNow();
    _sub = _orders.changes.listen((_) => _changed());
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final bool seen = Visibility.of(context);
    if (seen == _seen) return;
    _seen = seen;
    if (seen) _changed();
  }

  @override
  void dispose() {
    unawaited(_sub.cancel());
    super.dispose();
  }

  Set<String> _openNow() => <String>{
    for (final PartnerOrder o in _orders.active) o.uuid,
  };

  bool get _isOther =>
      _branch != widget.data.session.branchId ||
      _day != tashkentDay(widget.data.clock.now());

  void _changed() {
    if (!mounted) return;
    final Set<String> open = _openNow();
    if (open.length != _open.length || !open.containsAll(_open)) _due = true;
    _open = open;
    if (!_seen) return;
    if (_loaded) setState(() {});
    // Also what a read that failed left undone
    if (_due || _isOther) unawaited(_work());
  }

  Future<void> _read() {
    _due = true;
    return _work();
  }

  Future<void> _work() async {
    if (_busy) return;
    _busy = true;
    try {
      while (mounted && (_due || _isOther || _more)) {
        final bool more = _more && !_due && !_isOther;
        final bool answered = more ? await _nextPage() : await _all();
        if (more) _more = false;
        if (!answered) break;
      }
    } finally {
      _busy = false;
    }
    if (mounted) setState(() => _more = false);
  }

  /// Every page that is shown, again: an order far down that has ended since is nowhere else. What is shown stays until
  /// the answers are there. `false`: no answer.
  Future<bool> _all() async {
    if (_isOther) {
      _rows.clear();
      _cursor = null;
      _loaded = false;
      _more = false;
      _problem = null;
    }
    final DateTime day = _day = tashkentDay(widget.data.clock.now());
    final int? branch = _branch = widget.data.session.branchId;
    _due = false;
    final DateTime? oldest = _oldest(_rows.values);
    final Set<String> missing = _rows.keys.toSet();
    final List<PartnerOrder> read = <PartnerOrder>[];
    String? cursor;
    PartnerException? problem;
    try {
      do {
        final OrderPage page = await _orders.history(
          day: day,
          cursor: cursor,
          perPage: _rows.length > _page ? _most : _page,
        );
        if (!mounted) return false;
        for (final PartnerOrder o in page.orders) {
          read.add(o);
          missing.remove(o.uuid);
        }
        cursor = page.nextCursor;
        // As far down as before, and no further when one of them is gone
      } while (cursor != null &&
          missing.isNotEmpty &&
          !_isBefore(_oldest(read), oldest));
    } on PartnerException catch (e) {
      problem = e;
      _due = true;
    }
    if (!mounted) return false;
    // Another branch was chosen meanwhile: the answer is about the one before
    if (branch != widget.data.session.branchId) return true;
    setState(() {
      _problem = problem;
      if (problem == null) {
        _rows.clear();
        _cursor = cursor;
        _loaded = true;
      }
      _add(read);
    });
    return problem == null;
  }

  static const int _page = 30;
  static const int _most = 100;

  static DateTime? _oldest(Iterable<PartnerOrder> orders) {
    DateTime? oldest;
    for (final PartnerOrder o in orders) {
      final DateTime? at = o.createdAt;
      if (at != null && (oldest == null || at.isBefore(oldest))) oldest = at;
    }
    return oldest;
  }

  static bool _isBefore(DateTime? a, DateTime? b) =>
      a != null && b != null && a.isBefore(b);

  void _add(List<PartnerOrder> orders) {
    for (final PartnerOrder o in orders) {
      _rows[o.uuid] = o;
    }
  }

  void _readMore() {
    if (_more) return;
    setState(() {
      _more = true;
      _problem = null;
    });
    unawaited(_work());
  }

  Future<bool> _nextPage() async {
    final String? cursor = _cursor;
    if (cursor == null) return true;
    final int? branch = _branch;
    OrderPage? page;
    PartnerException? problem;
    try {
      page = await _orders.history(day: _day!, cursor: cursor);
    } on PartnerException catch (e) {
      problem = e;
    }
    if (!mounted) return false;
    if (branch != widget.data.session.branchId) return true;
    setState(() {
      _problem = problem;
      if (page != null) {
        _add(page.orders);
        _cursor = page.nextCursor;
      }
    });
    return problem == null;
  }

  /// What the live list knows of an order is newer than the page it came with.
  List<PartnerOrder> get _shown =>
      <PartnerOrder>[
        for (final PartnerOrder o in _rows.values)
          _newer(o, _orders.find(o.uuid)),
      ]..sort((PartnerOrder a, PartnerOrder b) {
        final DateTime? x = a.createdAt, y = b.createdAt;
        final int byTime = x == null || y == null ? 0 : y.compareTo(x);
        return byTime != 0 ? byTime : b.uuid.compareTo(a.uuid);
      });

  static PartnerOrder _newer(PartnerOrder row, PartnerOrder? live) {
    final DateTime? a = row.updatedAt, b = live?.updatedAt;
    return live != null && a != null && b != null && b.isAfter(a) ? live : row;
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerException? problem = _problem;
    if (!_loaded) {
      return problem == null
          ? const LoadingPanel()
          : ReadFailedPanel(
              problem: problem,
              onRetry: () {
                setState(() => _problem = null);
                unawaited(_read());
              },
            );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        // After midnight "today" is short: where the evening's orders are
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
          child: Text(
            tr.t('orders.history.since'),
            key: const Key('orders-history-since'),
            style: RzType.footnote.copyWith(color: context.rz.fgMuted),
          ),
        ),
        Expanded(
          child: OrderList(
            orders: _shown,
            data: widget.data,
            onOpen: widget.onOpen,
            onRefresh: _read,
            empty: EmptyState(
              icon: Icons.today_outlined,
              title: tr.t('orders.empty.history'),
            ),
            footer: PageFooter(
              hasMore: _cursor != null,
              loading: _more,
              problem: problem,
              onMore: () =>
                  _cursor == null || _due ? unawaited(_read()) : _readMore(),
            ),
          ),
        ),
      ],
    );
  }
}
