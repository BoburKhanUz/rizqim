import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import 'delivery_words.dart';

/// Orders that are over, newest first. From the server only, and without customers: neither is kept on the phone.
class HistoryPage extends StatefulWidget {
  const HistoryPage({super.key});

  @override
  State<HistoryPage> createState() => _HistoryPageState();
}

class _HistoryPageState extends State<HistoryPage> {
  bool _started = false;
  bool _loading = false;

  /// This opening has its first page: an older visit's list is not shown as today's.
  bool _loaded = false;
  CourierApiException? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load({bool more = false}) async {
    final CourierStore? store = CourierScope.of(context).session.store;
    if (store == null || _loading) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    CourierApiException? error;
    try {
      await (more ? store.loadMoreHistory() : store.loadHistory());
    } on CourierApiException catch (e) {
      error = e;
    } on StateError {
      // the session ended: the shell closes this page
    }
    if (!mounted) return;
    setState(() {
      _loading = false;
      _error = error;
      if (error == null) _loaded = true;
    });
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('orders.history'))),
      body: SafeArea(
        child: ListenableBuilder(
          listenable: services.session,
          builder: (BuildContext context, Widget? _) {
            final CourierStore? store = services.session.store;
            final List<Delivery> all = _loaded && store != null
                ? store.history
                : const <Delivery>[];
            return RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(12),
                children: <Widget>[
                  for (final Delivery d in all)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: _row(context, d, store!),
                    ),
                  if (_loaded && all.isEmpty && !_loading)
                    EmptyState(
                      icon: Icons.history,
                      title: tr.t('orders.history.empty'),
                    ),
                  if (_error != null)
                    Notice(
                      tone: NoticeTone.warning,
                      text: errorText(tr, _error!),
                      actionKey: const Key('history-retry'),
                      actionLabel: tr.t('common.retry'),
                      onAction: () => _load(more: _loaded),
                    )
                  else if (_loading)
                    const Padding(
                      padding: EdgeInsets.all(24),
                      child: Center(child: CircularProgressIndicator()),
                    )
                  else if (_loaded && (store?.historyHasMore ?? false))
                    OutlinedButton(
                      key: const Key('history-more'),
                      onPressed: () => _load(more: true),
                      child: Text(tr.t('orders.history.more')),
                    ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _row(BuildContext context, Delivery d, CourierStore store) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final bool delivered = d.state == DeliveryState.delivered;
    final DateTime? at = d.times.endedAt ?? d.times.completedAt;
    final String? charged = lostChargeText(tr, d);
    return Card(
      key: Key('history-${d.uuid}'),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: <Widget>[
            Icon(
              delivered ? Icons.check_circle : Icons.cancel_outlined,
              color: delivered ? c.success : c.danger,
              size: 28,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: <Widget>[
                  Text(
                    tr.t('orders.code', <String, Object?>{'code': d.orderCode}),
                    style: RzType.headline,
                  ),
                  if (d.storeName != null)
                    Text(d.storeName!, style: RzType.body),
                  Text(stateText(tr, d), style: RzType.body),
                  if (at != null)
                    Text(
                      formatDateTime(
                        at,
                        locale: localeOf(tr),
                        now: store.now(),
                      ),
                      style: RzType.body.copyWith(color: c.fgMuted),
                    ),
                  if (delivered)
                    Text(
                      d.payment.collectsCash
                          ? tr.t('orders.history.cash', <String, Object?>{
                              'sum': moneyText(tr, d.payment.cashToCollect),
                            })
                          : tr.t('orders.money.paid'),
                      style: RzType.body,
                    ),
                  // RIZQIM pays its courier for the way, also when nobody took the order
                  if ((store.isFleet || (delivered && store.cash != null)) &&
                      d.earning != null)
                    Text(
                      tr.t('orders.history.earned', <String, Object?>{
                        'sum': moneyText(tr, d.earning!),
                      }),
                      style: RzType.body,
                    ),
                  if (!delivered && d.foodLostAt != null)
                    Text(tr.t('orders.lost'), style: RzType.body),
                  if (charged != null) Text(charged, style: RzType.body),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
