import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import '../earnings/routes.dart';
import '../orders/delivery_words.dart';
import '../orders/work_widgets.dart';
import 'routes.dart';

/// "Pul": who owes whom, the food in hand, the limit, and every line of the account. A section of the shell (no
/// `Scaffold`). The numbers are the store's last known ones, also without a connection, with their time; the lines are
/// read from the server when the page is looked at, and again when the numbers change.
class CashPage extends StatefulWidget {
  const CashPage({super.key});

  @override
  State<CashPage> createState() => _CashPageState();
}

class _CashPageState extends State<CashPage> {
  CourierServices? _services;
  bool _seen = false;
  bool _loading = false;

  /// The numbers changed while the lines were being read.
  bool _again = false;
  bool _loaded = false;
  CourierApiException? _error;

  /// The numbers the lines on the screen belong to.
  String? _numbers;

  bool get _looking => _services!.tab.value == cashRoute;

  static String _numbersOf(CashSummary? c) =>
      '${c?.balance} ${c?.held} ${c?.limit}';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_services != null) return;
    _services = CourierScope.of(context)
      ..tab.addListener(_changed)
      ..session.addListener(_changed);
    // Not while the shell is being built: the store tells its listeners at once
    WidgetsBinding.instance.addPostFrameCallback((_) => _changed());
  }

  @override
  void dispose() {
    _services?.tab.removeListener(_changed);
    _services?.session.removeListener(_changed);
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    final bool looking = _looking;
    final bool opened = looking && !_seen;
    _seen = looking;
    if (!looking) return;
    final String now = _numbersOf(_services!.session.store?.cash);
    if (opened || (_numbers != null && now != _numbers)) unawaited(_load());
  }

  Future<void> _load({bool more = false}) async {
    final CourierStore? store = _services!.session.store;
    if (store == null || store.cash == null) return;
    if (_loading) {
      _again = !more;
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    CourierApiException? error;
    var there = _loaded;
    do {
      _again = false;
      error = null;
      _numbers = _numbersOf(store.cash);
      try {
        if (more) {
          await store.loadMoreCash();
        } else {
          // `false`: this server has no such page yet; the numbers above are all there is
          there = await store.loadCash();
          _numbers = _numbersOf(store.cash);
        }
      } on CourierApiException catch (e) {
        error = e;
      } on StateError {
        return; // the session ended: the shell closes this page
      }
      if (!mounted) return;
      more = false;
    } while (_again);
    setState(() {
      _loading = false;
      _error = error;
      _loaded = there;
    });
  }

  Future<void> _refresh() async {
    await _services!.session.store?.refresh();
    if (mounted) await _load();
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: CourierScope.of(context).session,
    builder: (BuildContext context, Widget? _) {
      final CourierStore? store = CourierScope.of(context).session.store;
      final CashSummary? cash = store?.cash;
      if (store == null || cash == null) return const SizedBox.shrink();
      return RefreshIndicator(
        onRefresh: _refresh,
        child: _content(context, store, cash),
      );
    },
  );

  Widget _content(BuildContext context, CourierStore store, CashSummary cash) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final List<CashEntry> entries = store.cashEntries;
    final DateTime? asOf = store.cashAsOf;
    final bool old = store.unanswered != null || store.refreshError != null;
    final String? time = asOf == null
        ? null
        : formatDateTime(asOf, locale: localeOf(tr), now: store.now());
    return ListView(
      key: const Key('cash-list'),
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(12),
      children: <Widget>[
        _standing(tr, c, cash),
        const SizedBox(height: 8),
        if (time != null)
          old
              ? Notice(
                  key: const Key('cash-old'),
                  tone: NoticeTone.warning,
                  text: tr.t('cash.asOf.old', <String, Object?>{'time': time}),
                )
              : Text(
                  tr.t('cash.asOf', <String, Object?>{'time': time}),
                  key: const Key('cash-as-of'),
                  style: RzType.body.copyWith(color: c.fgMuted),
                ),
        const SizedBox(height: 10),
        WorkCard(
          children: <Widget>[
            Text(
              tr.t('cash.held'),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            Text(
              moneyText(tr, cash.held),
              key: const Key('cash-held'),
              style: RzType.title,
            ),
            const SizedBox(height: 12),
            Text(
              tr.t('cash.limit'),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            Text(
              moneyText(tr, cash.limit),
              key: const Key('cash-limit'),
              style: RzType.title,
            ),
            Text(
              tr.t(
                tiyinOf(cash.limit) > 0 ? 'cash.limit.text' : 'cash.limit.zero',
              ),
              style: RzType.body,
            ),
          ],
        ),
        const SizedBox(height: 10),
        OutlinedButton.icon(
          key: const Key('cash-earnings'),
          onPressed: () => unawaited(
            Navigator.of(context).pushNamed<Object?>(earningsRoute),
          ),
          style: OutlinedButton.styleFrom(
            minimumSize: const Size.fromHeight(56),
            textStyle: RzType.headline,
            foregroundColor: c.fg,
          ),
          icon: const Icon(Icons.trending_up),
          label: Text(tr.t('earnings.title')),
        ),
        const SizedBox(height: 16),
        if (_loaded || entries.isNotEmpty || _loading || _error != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(tr.t('cash.history'), style: RzType.title),
          ),
        for (final CashEntry e in entries)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: _row(tr, c, e, store.now()),
          ),
        if (_error != null)
          Notice(
            key: const Key('cash-error'),
            tone: NoticeTone.warning,
            text: errorText(tr, _error!),
            actionKey: const Key('cash-retry'),
            actionLabel: tr.t('common.retry'),
            onAction: _load,
          )
        else if (_loading)
          const Padding(
            padding: EdgeInsets.all(24),
            child: Center(child: CircularProgressIndicator()),
          )
        else if (_loaded && entries.isEmpty)
          Text(
            tr.t('cash.history.empty'),
            key: const Key('cash-empty'),
            style: RzType.headline.copyWith(color: c.fgMuted),
          )
        else if (store.cashHasMore)
          OutlinedButton(
            key: const Key('cash-more'),
            onPressed: () => _load(more: true),
            style: OutlinedButton.styleFrom(
              minimumSize: const Size.fromHeight(56),
            ),
            child: Text(tr.t('cash.history.more')),
          ),
      ],
    );
  }

  /// Who owes whom, in words and a colour.
  Widget _standing(AppL10n tr, RzColors c, CashSummary cash) {
    final int balance = tiyinOf(cash.balance);
    final (
      Color back,
      Color front,
      IconData icon,
      String title,
      String text,
    ) = balance > 0
        ? (
            c.warning,
            c.onWarning,
            Icons.payments_outlined,
            tr.t('cash.owe'),
            tr.t('cash.owe.text'),
          )
        : balance < 0
        ? (
            c.success,
            c.onSuccess,
            Icons.savings_outlined,
            tr.t('cash.owed'),
            tr.t('cash.owed.text'),
          )
        : (
            c.surface,
            c.fg,
            Icons.check_circle_outline,
            tr.t('cash.even'),
            tr.t('cash.even.text'),
          );
    return Semantics(
      container: true,
      child: DecoratedBox(
        key: const Key('cash-standing'),
        decoration: BoxDecoration(
          color: back,
          borderRadius: BorderRadius.circular(RzRadius.card),
          border: balance == 0 ? Border.all(color: c.line) : null,
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 4,
            children: <Widget>[
              Row(
                children: <Widget>[
                  Icon(icon, color: front, size: 30),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      title,
                      style: RzType.headline.copyWith(color: front),
                    ),
                  ),
                ],
              ),
              if (balance != 0)
                // Smaller rather than broken in the middle, with large text
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    moneyText(tr, amountOf(balance.abs())),
                    key: const Key('cash-balance'),
                    style: RzType.display.copyWith(color: front),
                  ),
                ),
              Text(text, style: RzType.body.copyWith(color: front)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _row(AppL10n tr, RzColors c, CashEntry e, DateTime now) {
    final int after = tiyinOf(e.balanceAfter);
    final String at = e.createdAt == null
        ? ''
        : formatDateTime(e.createdAt, locale: localeOf(tr), now: now);
    return Card(
      key: Key('cash-entry-${e.uuid}'),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 2,
          children: <Widget>[
            Text(entryText(tr, e), style: RzType.headline),
            // Without a sign: the words above and below say which way it went
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                moneyText(tr, amountOf(tiyinOf(e.amount).abs())),
                style: RzType.title,
              ),
            ),
            Text(
              after == 0
                  ? tr.t('cash.after.even')
                  : tr.t(
                      after > 0 ? 'cash.after.owe' : 'cash.after.owed',
                      <String, Object?>{
                        'sum': moneyText(tr, amountOf(after.abs())),
                      },
                    ),
              style: RzType.body,
            ),
            if (e.note != null)
              Text(
                // The store charges or forgives by hand: its own words are the reason
                e.type == CashEntryType.adjustment
                    ? tr.t('cash.reason', <String, Object?>{'text': e.note})
                    : e.note!,
                style: RzType.body,
              ),
            Text(
              <String>[
                if (e.orderCode != null)
                  tr.t('orders.code', <String, Object?>{'code': e.orderCode}),
                if (at.isNotEmpty) at,
              ].join(', '),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
          ],
        ),
      ),
    );
  }

  /// What a line is for; a type of a newer server is "another entry" with its sum and time.
  static String entryText(AppL10n tr, CashEntry e) => switch (e.type) {
    CashEntryType.collected => tr.t('cash.type.collected'),
    CashEntryType.handover => tr.t('cash.type.handover'),
    CashEntryType.payout => tr.t('cash.type.payout'),
    CashEntryType.feeKept => tr.t('cash.type.feeKept'),
    CashEntryType.goodsLost => tr.t('cash.type.goodsLost'),
    CashEntryType.shortage => tr.t('cash.type.shortage'),
    CashEntryType.nonCash => tr.t('cash.type.nonCash'),
    CashEntryType.adjustment when tiyinOf(e.amount) > 0 => tr.t(
      'cash.type.adjustment.more',
    ),
    CashEntryType.adjustment => tr.t('cash.type.adjustment.less'),
    CashEntryType.unknown => tr.t('cash.type.unknown'),
  };
}
