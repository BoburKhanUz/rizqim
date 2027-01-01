import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/load_view.dart';
import '../../shell/session_builder.dart';
import '../../shell/store_time.dart';
import '../orders/order_widgets.dart' show EverySecond;
import '../orders/order_words.dart' show statusWord;
import 'routes.dart';
import 'today_words.dart';
import 'yesterday_card.dart';

/// "Bugun": the day's orders by status, the money of the delivered ones, and how the alarms were answered, for the
/// branch chosen in the shell or for all. A section of the shell, for whoever has `reports.view`.
///
/// Read when the section is opened (the shell builds every section at once, and nobody may ever look at this one),
/// again when somebody comes back to it after a minute, and when pulled down. The figures of one branch never stand
/// under the name of another.
class TodayPage extends StatefulWidget {
  const TodayPage({super.key});

  @override
  State<TodayPage> createState() => _TodayPageState();
}

class _TodayPageState extends State<TodayPage> with EverySecond<TodayPage> {
  late final AppLifecycleListener _lifecycle;
  PartnerServices? _services;

  /// The person, the store and the branch the figures are of, and whether costs may be seen.
  (int, int, int?, bool)? _scope;

  /// Another one with every scope: an answer for the branch before has nowhere to go then.
  GlobalKey<LoadViewState<TodaySummary>> _view =
      GlobalKey<LoadViewState<TodaySummary>>();
  YesterdayTeller? _yesterday;

  /// Those that had no card when they were left: no place is kept for it the next time.
  final Set<(int, int, int?, bool)> _cardless = <(int, int, int?, bool)>{};
  bool _opened = false;
  DateTime? _askedAt;
  int _asks = 0;

  /// The server says that these figures are not (any more) the person's to see; the key of the text.
  String? _refused;

  /// The server counts once a minute.
  static const Duration _fresh = Duration(minutes: 1);

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(onResume: _look);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final PartnerServices services = PartnerScope.of(context);
    if (services == _services) return;
    _services?.tab.removeListener(_look);
    _services = services..tab.addListener(_look);
    _opened = _onScreen;
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    _services?.tab.removeListener(_look);
    _yesterday?.dispose();
    super.dispose();
  }

  bool get _onScreen => _services!.tab.value == todayRoute;

  @override
  void second() {
    final bool covered = !(ModalRoute.isCurrentOf(context) ?? true);
    if (_refused == null && !covered) _yesterday?.loadAgain();
  }

  void _look() {
    if (!mounted || !_onScreen) return;
    if (!_opened) return setState(() => _opened = true);
    final DateTime? asked = _askedAt;
    if (asked == null ||
        _services!.data.clock.now().difference(asked) >= _fresh) {
      unawaited(_view.currentState?.reload());
    }
  }

  Future<TodaySummary> _load(int? branch) async {
    final PartnerData data = _services!.data;
    _askedAt = data.clock.now();
    final int ask = ++_asks;
    unawaited(_yesterday?.load());
    try {
      return await data.today.load(branchId: branch);
    } on PartnerException catch (e) {
      final bool noBranch = e.reason == PartnerRefusal.notFound;
      final bool last = ask == _asks && _scope?.$3 == branch;
      if (mounted && last && (e.isForbidden || noBranch)) {
        setState(() => _refused = noBranch ? 'noBranch' : 'noRight');
        // The section goes, or the branch does, with the next bootstrap
        unawaited(data.refresh());
      }
      rethrow;
    }
  }

  void _again() => setState(() {
    _refused = null;
    _view = GlobalKey<LoadViewState<TodaySummary>>();
  });

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final Bootstrap? me = session.bootstrap;
      if (me == null) return const SizedBox.shrink();
      final (int, int, int?, bool) scope = (
        me.userId,
        me.storeId,
        session.branchId,
        seesCosts(me),
      );
      if (scope != _scope) {
        if (_yesterday?.hadCard case final bool had) {
          had ? _cardless.remove(_scope) : _cardless.add(_scope!);
        }
        _scope = scope;
        _yesterday?.dispose();
        _yesterday = YesterdayTeller(
          _services!.data,
          branchId: scope.$3,
          timezone: me.timezone,
          keepsPlace: !_cardless.contains(scope),
        );
        _view = GlobalKey<LoadViewState<TodaySummary>>();
        _refused = null;
        _opened = _onScreen;
      }
      if (!_opened) return const SizedBox.shrink();
      if (_refused case final String key) {
        return TodayRefused(key, onAgain: _again);
      }
      return LoadView<TodaySummary>(
        key: _view,
        load: () => _load(scope.$3),
        builder: (
          BuildContext context,
          TodaySummary t,
          LoadViewState<TodaySummary> _,
        ) => _figures(context, me, t),
      );
    },
  );

  List<Widget> _figures(BuildContext context, Bootstrap me, TodaySummary t) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    final bool alarms = t.answeredAlarms > 0 || t.missedAlarms > 0;
    return <Widget>[
      YesterdayCard(
        _yesterday!,
        key: const Key('today-yesterday'),
        onTap: () => Navigator.of(context).pushNamed<Object?>(yesterdayRoute),
      ),
      Text(
        tr.t('today.scope', <String, Object?>{
          'day': todayDayWord(t.day),
          'branch': _branchName(tr, me, t.branchId),
        }),
        key: const Key('today-scope'),
        style: RzType.headline.copyWith(color: c.fg),
      ),
      const SizedBox(height: 2),
      Text(
        tr.t('today.computed', <String, Object?>{
          'time': momentLabel(
            tr,
            t.computedAt,
            now: _services!.data.clock.now(),
            timezone: me.timezone,
          ),
        }),
        key: const Key('today-computed'),
        style: muted,
      ),
      const SizedBox(height: 12),
      if (t.isEmpty)
        EmptyState(
          key: const Key('today-empty'),
          icon: Icons.wb_sunny_outlined,
          title: tr.t('today.empty'),
          message: tr.t('today.empty.text'),
        )
      else ...<Widget>[
        _Panel(
          children: <Widget>[
            MergeSemantics(
              child: Column(
                key: const Key('today-revenue'),
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(tr.t('today.revenue'), style: muted),
                  const SizedBox(height: 4),
                  // On one line, whatever the sum and the size of the letters
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: AlignmentDirectional.centerStart,
                    child: Text(
                      exactMoney(tr, t.revenue),
                      style: RzType.title.copyWith(
                        color: c.fg,
                        fontSize: 28,
                        height: 1.2,
                      ),
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(tr.t('today.revenue.text'), style: muted),
                ],
              ),
            ),
            const Divider(height: 24),
            _Line(
              key: const Key('today-average'),
              label: tr.t('today.average'),
              value: exactMoney(tr, t.averageCheck),
            ),
          ],
        ),
        SectionHeading(
          tr.t('today.orders', <String, Object?>{'n': t.ordersCount}),
        ),
        _Panel(
          children: <Widget>[
            for (final TodayStatus s in t.byStatus)
              _Line(
                key: Key('today-status-${s.code}'),
                icon: StatusBadge.iconOf(OrderStatus.fromWire(s.code)),
                label: s.code == 'delivered'
                    ? tr.t('orders.status.deliveredAny')
                    : statusWord(tr, s.code, fallback: s.label),
                value: '${s.count}',
              ),
          ],
        ),
        SectionHeading(tr.t('today.lost')),
        _Panel(
          children: <Widget>[
            _Line(
              key: const Key('today-canceled'),
              label: tr.t('today.canceled'),
              value: '${t.canceledCount}',
            ),
            _Line(
              key: const Key('today-refunded'),
              label: tr.t('today.refunded'),
              value: '${t.refundedCount}',
            ),
          ],
        ),
      ],
      // An empty day may still have the alarm of an order from before midnight
      if (alarms || !t.isEmpty) ...<Widget>[
        SectionHeading(tr.t('today.alarm')),
        _Panel(
          children: <Widget>[
            _Line(
              key: const Key('today-alarm-time'),
              label: tr.t('today.alarm.time'),
              value: switch (t.answerTime) {
                final Duration d => answerTimeWord(tr, d),
                null => tr.t('today.alarm.noTime'),
              },
            ),
            _Line(
              key: const Key('today-alarm-answered'),
              label: tr.t('today.alarm.answered'),
              value: '${t.answeredAlarms}',
            ),
            _Line(
              key: const Key('today-alarm-missed'),
              icon: t.missedAlarms > 0 ? Icons.warning_amber_rounded : null,
              color: t.missedAlarms > 0 ? c.danger : null,
              label: tr.t('today.alarm.missed'),
              value: '${t.missedAlarms}',
              note: tr.t('today.alarm.missed.text'),
            ),
          ],
        ),
      ],
    ];
  }

  /// What the server counted, not what was asked for: a person of one branch gets that one.
  static String _branchName(AppL10n tr, Bootstrap me, int? id) {
    if (id == null) {
      return me.branches.length == 1
          ? me.branches.first.name
          : tr.t('common.branch.all');
    }
    for (final PartnerBranch b in me.branches) {
      if (b.id == id) return b.name;
    }
    return me.storeName;
  }
}

/// The server says that these figures are not (any more) the person's to see.
class TodayRefused extends StatelessWidget {
  const TodayRefused(this.text, {super.key, required this.onAgain});

  /// `noRight` or `noBranch`.
  final String text;
  final VoidCallback onAgain;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    child: EmptyState(
      key: const Key('today-refused'),
      icon: Icons.lock_outline,
      title: context.tr.t('today.$text'),
      message: context.tr.t('today.$text.text'),
      actionLabel: context.tr.t('common.retry'),
      onAction: onAgain,
    ),
  );
}

class _Panel extends StatelessWidget {
  const _Panel({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
    margin: EdgeInsets.zero,
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: children,
      ),
    ),
  );
}

/// A name and its figure on one line; with large letters the figure goes under the name instead of being cut.
class _Line extends StatelessWidget {
  const _Line({
    super.key,
    required this.label,
    required this.value,
    this.icon,
    this.color,
    this.note,
  });

  final String label;
  final String value;
  final IconData? icon;

  /// `null`: the colours of ordinary text.
  final Color? color;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return MergeSemantics(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                if (icon != null) ...<Widget>[
                  Icon(icon, size: 20, color: color ?? c.fgMuted),
                  const SizedBox(width: 10),
                ],
                Expanded(
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    spacing: 12,
                    children: <Widget>[
                      Text(
                        label,
                        style: RzType.body.copyWith(color: color ?? c.fg),
                      ),
                      Text(
                        value,
                        style: RzType.headline.copyWith(color: color ?? c.fg),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (note != null)
              Text(note!, style: RzType.body.copyWith(color: c.fgMuted)),
          ],
        ),
      ),
    );
  }
}
