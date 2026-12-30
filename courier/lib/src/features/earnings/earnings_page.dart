import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import '../orders/delivery_words.dart';
import '../orders/work_widgets.dart';
import 'routes.dart';

/// "Daromad": what the shift has brought so far, and the chosen days one by one. From the server only.
class EarningsPage extends StatefulWidget {
  const EarningsPage({super.key, this.section = false});

  /// In the shell's frame (no `Scaffold`): read whenever the section is opened. Only a RIZQIM courier has it, whose pay
  /// is RIZQIM's and who takes no cash.
  final bool section;

  @override
  State<EarningsPage> createState() => _EarningsPageState();
}

class _EarningsPageState extends State<EarningsPage> {
  /// The server gives at most 90 days between the first and the last.
  static const List<int> _periods = <int>[1, 7, 30, 90];

  int _days = 7;
  bool _started = false;
  ValueNotifier<String>? _tab;
  bool _loading = false;

  /// Counts the requests: the answer for a period that is not chosen any more is dropped.
  int _asked = 0;
  Earnings? _earnings;
  ShiftEarnings? _shift;

  /// The server has no such page yet.
  bool _notYet = false;
  CourierApiException? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (!widget.section) {
      _load();
      return;
    }
    _tab = CourierScope.of(context).tab..addListener(_opened);
    _opened();
  }

  @override
  void dispose() {
    _tab?.removeListener(_opened);
    super.dispose();
  }

  void _opened() {
    if (_tab!.value == earningsRoute) _load();
  }

  static String _day(DateTime t) {
    String p(int n) => n.toString().padLeft(2, '0');
    return '${t.year}-${p(t.month)}-${p(t.day)}';
  }

  Future<void> _load() async {
    final CourierStore? store = CourierScope.of(context).session.store;
    if (store == null) return;
    final int asked = ++_asked;
    setState(() {
      _loading = true;
      _error = null;
    });
    final DateTime today = store.now().toLocal();
    CourierApiException? error;
    Earnings? earnings;
    ShiftEarnings? shift;
    var notYet = false;
    try {
      // Without `to`: the server's own today
      earnings = await store.loadEarnings(
        from: _day(DateTime(today.year, today.month, today.day - _days + 1)),
      );
      notYet = earnings == null;
      if (!notYet) shift = await store.loadShiftEarnings();
    } on CourierApiException catch (e) {
      error = e;
    } on StateError {
      return; // the session ended: the shell closes this page
    }
    if (!mounted || asked != _asked) return;
    setState(() {
      _loading = false;
      _error = error;
      _notYet = notYet;
      if (earnings != null) _earnings = earnings;
      if (error == null) _shift = shift;
    });
  }

  void _choose(int days) {
    if (days == _days) return;
    setState(() {
      _days = days;
      _earnings = null;
    });
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final Widget page = RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        key: const Key('earnings-list'),
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(12),
        children: _notYet
            ? <Widget>[
                EmptyState(
                  key: const Key('earnings-not-yet'),
                  icon: Icons.trending_up,
                  title: tr.t('earnings.notYet'),
                ),
              ]
            : _content(context, tr),
      ),
    );
    if (widget.section) return page;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('earnings.title'))),
      body: SafeArea(child: page),
    );
  }

  List<Widget> _content(BuildContext context, AppL10n tr) {
    final RzColors c = context.rz;
    final Earnings? e = _earnings;
    final ShiftEarnings? shift = _shift;
    final bool noPay =
        !widget.section &&
        CourierScope.of(context).session.store?.settings?.payMode ==
            PayMode.none &&
        e != null &&
        tiyinOf(e.total) == 0;
    return <Widget>[
      if (shift != null) ...<Widget>[
        WorkCard(
          title: tr.t('earnings.shift'),
          children: <Widget>[
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                moneyText(tr, shift.total),
                key: const Key('earnings-shift'),
                style: RzType.display,
              ),
            ),
            Text(
              tr.t('earnings.count', <String, Object?>{
                'count': shift.deliveries,
              }),
              style: RzType.body,
            ),
          ],
        ),
        const SizedBox(height: 12),
      ],
      Wrap(
        spacing: 8,
        runSpacing: 4,
        children: <Widget>[
          for (final int days in _periods)
            ChoiceChip(
              key: Key('earnings-period-$days'),
              materialTapTargetSize: MaterialTapTargetSize.padded,
              label: Text(
                days == 1
                    ? tr.t('earnings.today')
                    : tr.t('earnings.days', <String, Object?>{'count': days}),
                style: RzType.headline,
              ),
              selected: days == _days,
              onSelected: (_) => _choose(days),
            ),
        ],
      ),
      const SizedBox(height: 12),
      if (_error != null)
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Notice(
            tone: NoticeTone.warning,
            text: errorText(tr, _error!),
            actionKey: const Key('earnings-retry'),
            actionLabel: tr.t('common.retry'),
            onAction: _load,
          ),
        )
      else if (_loading && e == null)
        const Padding(
          padding: EdgeInsets.all(24),
          child: Center(child: CircularProgressIndicator()),
        ),
      if (noPay)
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Notice(
            key: const Key('earnings-no-pay'),
            text: tr.t('earnings.noPay'),
          ),
        ),
      if (e != null) ...<Widget>[
        WorkCard(
          title: tr.t('earnings.total'),
          children: <Widget>[
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                moneyText(tr, e.total),
                key: const Key('earnings-total'),
                style: RzType.display,
              ),
            ),
            Text(
              tr.t('earnings.count', <String, Object?>{'count': e.deliveries}),
              style: RzType.body,
            ),
            if (e.paid case final String sum)
              Text(
                tr.t('earnings.paid', <String, Object?>{
                  'sum': moneyText(tr, sum),
                }),
                key: const Key('earnings-paid'),
                style: RzType.body,
              ),
            if (e.unpaid case final String sum)
              Text(
                tr.t('earnings.unpaid', <String, Object?>{
                  'sum': moneyText(tr, sum),
                }),
                key: const Key('earnings-unpaid'),
                style: RzType.body,
              ),
            if (!widget.section)
              Text(
                tr.t('earnings.cash', <String, Object?>{
                  'sum': moneyText(tr, e.cashCollected),
                }),
                style: RzType.body,
              ),
          ],
        ),
        const SizedBox(height: 16),
        if (e.days.isEmpty)
          Text(
            tr.t('earnings.empty'),
            key: const Key('earnings-empty'),
            style: RzType.headline.copyWith(color: c.fgMuted),
          )
        else ...<Widget>[
          Text(tr.t('earnings.byDay'), style: RzType.title),
          const SizedBox(height: 8),
          for (final EarningsDay d in e.days.reversed)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Card(
                key: Key('earnings-day-${d.date}'),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 2,
                    children: <Widget>[
                      Text(
                        formatDate(
                          d.date,
                          locale: localeOf(tr),
                          now: CourierScope.of(context).session.store?.now(),
                        ),
                        style: RzType.headline,
                      ),
                      Text(moneyText(tr, d.amount), style: RzType.title),
                      Text(
                        tr.t('earnings.count', <String, Object?>{
                          'count': d.deliveries,
                        }),
                        style: RzType.body,
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ],
    ];
  }
}
