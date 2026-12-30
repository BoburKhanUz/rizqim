import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/navigation.dart';
import '../../shell/wait.dart';
import '../alerts/offer_watch.dart';
import '../shift/routes.dart';
import 'delivery_words.dart';
import 'routes.dart';
import 'work_widgets.dart';

/// The courier's work: offers, what is in hand, what the server refused. A section of the shell (no `Scaffold`); it
/// is always built, so the watch for new offers lives here too.
class OrdersPage extends StatelessWidget {
  const OrdersPage({super.key});

  @override
  Widget build(BuildContext context) {
    final CourierServices services = CourierScope.of(context);
    return OfferWatch(
      child: ListenableBuilder(
        listenable: services.session,
        builder: (BuildContext context, Widget? _) {
          final CourierStore? store = services.session.store;
          if (store == null) return const SizedBox.shrink();
          // Once a second only while an offer runs out
          return WaitBuilder(
            left: () {
              final DateTime? end = store.offers.firstOrNull?.offerExpiresAt;
              return end?.difference(store.now());
            },
            builder: (BuildContext context, Duration? _) => RefreshIndicator(
              onRefresh: store.refresh,
              child: _list(context, store),
            ),
          );
        },
      ),
    );
  }

  Widget _list(BuildContext context, CourierStore store) {
    final AppL10n tr = context.tr;
    final List<Delivery> offers = store.offers;
    final List<Delivery> work =
        <Delivery>[
          for (final Delivery d in store.deliveries)
            if (d.state != DeliveryState.offered) d,
        ]..sort((Delivery a, Delivery b) {
          final int by = urgency(a).compareTo(urgency(b));
          return by != 0 ? by : a.sequence.compareTo(b.sequence);
        });
    final bool idle = offers.isEmpty && work.isEmpty;
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) =>
          SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: box.maxHeight),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                  mainAxisAlignment: idle
                      ? MainAxisAlignment.center
                      : MainAxisAlignment.start,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 10,
                  children: <Widget>[
                    for (final QueuedAction issue in store.issues)
                      IssueNotice(issue),
                    for (final Delivery d in offers)
                      DeliveryTile(delivery: d, store: store),
                    for (final Delivery d in work)
                      DeliveryTile(delivery: d, store: store),
                    if (idle)
                      EmptyState(
                        icon: store.onShift
                            ? Icons.hourglass_empty
                            : Icons.schedule,
                        title: tr.t(
                          store.onShift
                              ? 'orders.empty.title'
                              : 'orders.noShift.title',
                        ),
                        message: tr.t(
                          store.onShift
                              ? 'orders.empty.text'
                              : 'orders.noShift.text',
                        ),
                      ),
                    if (idle && !store.onShift)
                      FilledButton(
                        key: const Key('orders-to-shift'),
                        onPressed: () => openTab(context, shiftRoute),
                        style: FilledButton.styleFrom(
                          minimumSize: const Size.fromHeight(60),
                          textStyle: RzType.headline,
                        ),
                        child: Text(tr.t('orders.noShift.open')),
                      ),
                    TextButton.icon(
                      key: const Key('orders-history'),
                      onPressed: () => unawaited(
                        Navigator.of(context)
                            .pushNamed<Object?>(ordersHistoryRoute),
                      ),
                      style: TextButton.styleFrom(
                        minimumSize: const Size.fromHeight(52),
                      ),
                      icon: const Icon(Icons.history),
                      label: Text(tr.t('orders.history')),
                    ),
                  ],
                ),
              ),
            ),
          ),
    );
  }
}

/// One delivery in the list: the state, where to, the money. The whole card opens it.
class DeliveryTile extends StatelessWidget {
  const DeliveryTile({super.key, required this.delivery, required this.store});

  final Delivery delivery;
  final CourierStore store;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final Delivery d = delivery;
    final (Color back, Color front) = switch (urgency(d)) {
      0 => (c.danger, c.onDanger),
      1 || 2 => (c.brand, c.onBrand),
      3 => (c.warning, c.onWarning),
      _ =>
        d.state == DeliveryState.offered
            ? (c.success, c.onSuccess)
            : (c.infoSoft, c.infoSoftFg),
    };
    final Duration? left = d.state == DeliveryState.offered
        ? d.offerExpiresAt?.difference(store.now())
        : null;
    // Where the courier goes next
    final bool toBranch =
        d.state == DeliveryState.accepted ||
        d.mustReturnFood ||
        d.dropoff == null;
    final String place = toBranch
        ? <String>[
            d.pickup.branchName,
            ?d.pickup.address,
          ].where((String s) => s.isNotEmpty).join('\n')
        : d.dropoff!.address;
    final bool waiting = store.pendingFor(d.uuid).isNotEmpty;
    final bool showMoney = !d.state.isFinal && !d.isHandingOver;
    final String? due = store.cashDue(d.uuid);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        key: Key('orders-tile-${d.uuid}'),
        onTap: () => unawaited(openDelivery(context, d.uuid)),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            ColoredBox(
              color: back,
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 10,
                ),
                child: Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        stateText(tr, d),
                        style: RzType.headline.copyWith(color: front),
                      ),
                    ),
                    if (left != null)
                      Text(
                        waitLabel(left),
                        style: RzType.title.copyWith(color: front),
                      ),
                    if (waiting)
                      Icon(
                        Icons.cloud_upload_outlined,
                        color: front,
                        semanticLabel: tr.t('orders.notSent'),
                      ),
                  ],
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 6,
                children: <Widget>[
                  Text(
                    tr.t('orders.code', <String, Object?>{'code': d.orderCode}),
                    style: RzType.body.copyWith(color: c.fgMuted),
                  ),
                  // The next place on top: the store's name, or the way to the customer with the store under it
                  if (d.storeName != null && toBranch)
                    Text(d.storeName!, style: RzType.display),
                  if (place.isNotEmpty) Text(place, style: RzType.title),
                  if (d.storeName != null && !toBranch)
                    Text(d.storeName!, style: RzType.headline),
                  if (store.isFleet && !d.state.isFinal && d.earning != null)
                    Text(
                      tr.t('alerts.offer.earning', <String, Object?>{
                        'sum': moneyText(tr, d.earning!),
                      }),
                      style: RzType.headline,
                    ),
                  if (showMoney)
                    Text(
                      d.payment.collectsCash
                          ? '${tr.t('orders.money.collect')}: '
                                '${moneyText(tr, d.payment.cashToCollect)}'
                          : tr.t(
                              d.payment.paid || d.payment.isCash
                                  ? 'orders.money.paid'
                                  : 'orders.money.unpaid',
                            ),
                      style: RzType.headline,
                    ),
                  if (due != null)
                    DecoratedBox(
                      key: Key('orders-due-${d.uuid}'),
                      decoration: BoxDecoration(
                        color: c.dangerSoft,
                        borderRadius: BorderRadius.circular(RzRadius.control),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 6,
                        ),
                        child: Row(
                          children: <Widget>[
                            Icon(
                              Icons.point_of_sale,
                              size: 22,
                              color: c.dangerSoftFg,
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                dueText(tr, due),
                                style: RzType.headline.copyWith(
                                  color: c.dangerSoftFg,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
