import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/links.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/navigation.dart';
import '../../shell/notice.dart';
import '../../shell/session_controller.dart';
import '../../shell/shell_notices.dart';
import '../../shell/wait.dart';
import '../alerts/decline_sheet.dart';
import '../alerts/offer_panel.dart';
import '../alerts/offer_watch.dart';
import '../confirm/routes.dart';
import '../failed/resolve_failure.dart';
import '../failed/routes.dart';
import '../onboarding/nav_sheet.dart';
import '../orders/delivery_words.dart';
import '../orders/routes.dart';
import '../orders/work_widgets.dart';
import 'routes.dart';

/// One delivery, from the offer to the end: what to do now, the money, where to, whom to call, what is in the bag,
/// and one big button for the next step. What was pressed is shown at once, also without a connection.
class OrderDetailPage extends StatefulWidget {
  const OrderDetailPage({super.key, required this.args});

  final OrderDetailArgs args;

  @override
  State<OrderDetailPage> createState() => _OrderDetailPageState();
}

class _OrderDetailPageState extends State<OrderDetailPage> {
  SessionController? _session;
  SeenOffers? _seen;

  /// The delivery as it was last on the phone: it leaves the store the moment it is over.
  Delivery? _last;
  bool _looking = false;

  /// The server says it is not this courier's.
  bool _gone = false;
  CourierApiException? _error;
  bool _busy = false;

  String get _uuid => widget.args.deliveryUuid;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_session != null) return;
    _session = CourierScope.of(context).session..addListener(_changed);
    final CourierStore? store = _session!.store;
    if (store == null) return;
    _seen = SeenOffers.of(store)..open.add(_uuid);
    _changed();
    if (_last == null) unawaited(_look());
  }

  @override
  void dispose() {
    _session?.removeListener(_changed);
    _seen?.open.remove(_uuid);
    super.dispose();
  }

  void _changed() {
    final CourierStore? store = _session!.store;
    if (store == null) return;
    final Delivery? now = store.delivery(_uuid);
    if (now == null) {
      if (_last != null) _gone = true;
      return;
    }
    _last = now;
    _gone = false;
    _error = null;
    if (now.state == DeliveryState.offered) _seen?.saw(now);
  }

  /// Opened from a notification the list does not know about yet.
  Future<void> _look() async {
    final CourierStore? store = _session!.store;
    if (store == null || _looking) return;
    setState(() {
      _looking = true;
      _error = null;
    });
    CourierApiException? error;
    var gone = false;
    try {
      gone = await store.fetchDelivery(_uuid) == null;
    } on CourierApiException catch (e) {
      error = e;
    } on StateError {
      return; // the session ended: the shell closes this page
    }
    if (!mounted) return;
    setState(() {
      _looking = false;
      _error = error;
      _gone = gone;
    });
  }

  // --- the steps ---------------------------------------------------------------------------------------------------

  Future<void> _press(
    CourierOpType type,
    Future<QueuedAction> Function(CourierStore store) press,
  ) async {
    if (_busy) return;
    setState(() => _busy = true);
    // An earlier refusal of this very step is answered by pressing again
    forgetIssues(_session!.store!, _uuid, type);
    await act(context, press);
    if (!mounted) return;
    setState(() => _busy = false);
  }

  void _pickedUp() => unawaited(
    _press(CourierOpType.pickedUp, (CourierStore s) => s.pickedUp(_uuid)),
  );

  void _arrived() => unawaited(
    _press(CourierOpType.arrived, (CourierStore s) => s.arrived(_uuid)),
  );

  Future<void> _returned() async {
    final AppL10n tr = context.tr;
    final bool sure = await askSure(
      context,
      title: tr.t('orderDetail.return.ask'),
      text: tr.t('orderDetail.return.askText'),
      yes: tr.t('orderDetail.return.yes'),
      yesKey: const Key('return-sure'),
    );
    if (!sure || !mounted) return;
    await _press(CourierOpType.returned, (CourierStore s) => s.returned(_uuid));
  }

  void _deliver() => unawaited(
    Navigator.of(context).pushNamed<Object?>(confirmRoute, arguments: _uuid),
  );

  void _fail() => unawaited(
    Navigator.of(context).pushNamed<Object?>(failedRoute, arguments: _uuid),
  );

  Future<void> _decline() async {
    if (await declineDelivery(context, _uuid) && mounted) _leave();
  }

  void _leave() => openTab(context, ordersRoute);

  Future<void> _callCustomer(CourierStore store, String phone) async {
    if (await openCall(context, phone)) countCall(store, _uuid);
  }

  // --- what is on the screen ---------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return ListenableBuilder(
      listenable: _session!,
      builder: (BuildContext context, Widget? _) {
        final CourierStore? store = _session!.store;
        final Delivery? d = _last;
        return Scaffold(
          appBar: AppBar(
            title: Text(
              d == null
                  ? tr.t('orderDetail.title')
                  : tr.t('orders.code', <String, Object?>{'code': d.orderCode}),
            ),
          ),
          body: store == null
              ? const SizedBox.shrink()
              : Column(
                  children: <Widget>[
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxHeight: MediaQuery.sizeOf(context).height * 0.3,
                      ),
                      child: const SingleChildScrollView(child: ShellNotices()),
                    ),
                    Expanded(child: _body(context, store, d)),
                  ],
                ),
        );
      },
    );
  }

  List<QueuedAction> _issues(CourierStore store) => <QueuedAction>[
    for (final QueuedAction a in store.issues)
      if (a.deliveryUuid == _uuid) a,
  ];

  Widget _body(BuildContext context, CourierStore store, Delivery? d) {
    final AppL10n tr = context.tr;
    if (d == null) {
      if (_gone) return _goneBody(tr, store);
      if (_error != null) {
        return _page(
          store: store,
          children: <Widget>[
            Notice(
              tone: NoticeTone.warning,
              text: errorText(tr, _error!),
              actionKey: const Key('detail-retry'),
              actionLabel: tr.t('common.retry'),
              onAction: _look,
            ),
          ],
          bar: const SizedBox.shrink(),
        );
      }
      return const Center(child: CircularProgressIndicator());
    }
    if (_gone) {
      // The last thing seen was the end the courier made themselves, and the server took it
      final bool finished =
          _issues(store).isEmpty &&
          (d.state == DeliveryState.delivered ||
              (d.state == DeliveryState.canceled &&
                  d.times.returnedAt != null));
      if (!finished && d.state != DeliveryState.offered) {
        return _goneBody(tr, store);
      }
      if (finished) return _done(tr, store, store.lostFood(_uuid) ?? d);
    }
    if (d.state == DeliveryState.offered) {
      return OfferPanel(offer: d, onClose: _leave);
    }
    if (d.isHandingOver) return _givingAway(tr, store, d);
    if (d.mustReturnFood) return _bringBack(tr, store, d);
    if (d.startsAgain) return _atBranch(tr, store, d);
    return switch (d.state) {
      DeliveryState.accepted => _atBranch(tr, store, d),
      DeliveryState.pickedUp ||
      DeliveryState.atCustomer => _onTheWay(tr, store, d),
      DeliveryState.failed => _failed(tr, store, d),
      DeliveryState.delivered || DeliveryState.canceled => _done(tr, store, d),
      _ => _page(
        store: store,
        children: <Widget>[
          _task(Icons.help_outline, tr.t('orderDetail.unknown')),
          _branch(tr, d),
        ],
        bar: _back(tr),
      ),
    };
  }

  Widget _page({
    required CourierStore store,
    required List<Widget> children,
    required Widget bar,
  }) {
    final List<QueuedAction> waiting = store.pendingFor(_uuid);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: <Widget>[
                for (final QueuedAction issue in _issues(store))
                  IssueNotice(issue, named: false),
                // While the answer is on its way there is nothing to tell
                if (waiting.isNotEmpty && !(store.online && store.sending))
                  PendingNotice(
                    key: const Key('detail-pending'),
                    actions: waiting,
                  ),
                ...children,
              ],
            ),
          ),
        ),
        bar,
      ],
    );
  }

  Widget _goneBody(AppL10n tr, CourierStore store) => _page(
    store: store,
    children: <Widget>[
      _task(
        Icons.assignment_return_outlined,
        tr.t('orderDetail.gone'),
        key: const Key('detail-gone'),
        text: tr.t('orderDetail.gone.text'),
      ),
    ],
    bar: _back(tr),
  );

  Widget _back(AppL10n tr) =>
      ActionBar(label: tr.t('orderDetail.back'), onMain: _leave);

  Widget _atBranch(AppL10n tr, CourierStore store, Delivery d) => _page(
    store: store,
    children: <Widget>[
      _task(Icons.storefront, tr.t('orderDetail.toBranch')),
      _branch(tr, d, big: true),
      MoneyBlock.of(d),
      _items(tr, d),
      if (d.dropoff != null) _customer(tr, store, d),
    ],
    bar: ActionBar(
      due: store.cashDue(d.uuid),
      label: tr.t('orderDetail.pickedUp'),
      icon: Icons.shopping_bag_outlined,
      busy: _busy,
      onMain: _pickedUp,
      lessLabel:
          d.state == DeliveryState.accepted &&
              (store.settings?.declineEnabled ?? false)
          ? tr.t('orderDetail.decline')
          : null,
      onLess: _decline,
    ),
  );

  Widget _onTheWay(AppL10n tr, CourierStore store, Delivery d) {
    final DeliveryHandover? other = d.flags.handoverPending ? d.handover : null;
    if (other != null) {
      return _page(
        store: store,
        children: <Widget>[
          _task(
            Icons.sync_alt,
            tr.t('orderDetail.takeOver', <String, Object?>{
              'name': other.name ?? tr.t('orderDetail.otherCourier'),
            }),
            text: tr.t('orderDetail.takeOver.text'),
          ),
          _person(tr, other, call: true),
          _items(tr, d),
          MoneyBlock.of(d),
          _customer(tr, store, d),
        ],
        bar: ActionBar(
          due: store.cashDue(d.uuid),
          label: tr.t('orderDetail.takeOver.yes'),
          icon: Icons.shopping_bag_outlined,
          busy: _busy,
          onMain: _pickedUp,
        ),
      );
    }
    final bool there = d.state == DeliveryState.atCustomer;
    return _page(
      store: store,
      children: <Widget>[
        MoneyBlock.of(d),
        _customer(tr, store, d, big: true),
        if (d.confirmation == ConfirmationMode.byCode)
          Notice(text: tr.t('orderDetail.codeHint')),
        _items(tr, d),
        _branch(tr, d),
      ],
      bar: there
          ? ActionBar(
              label: tr.t('orderDetail.deliver'),
              icon: Icons.check_circle_outline,
              busy: _busy,
              onMain: _deliver,
              lessLabel: tr.t('orderDetail.fail'),
              onLess: _fail,
            )
          : ActionBar(
              label: tr.t('orderDetail.arrived'),
              icon: Icons.location_on_outlined,
              busy: _busy,
              onMain: _arrived,
              lessLabel: tr.t('orderDetail.wrongAddress'),
              onLess: _fail,
            ),
    );
  }

  Widget _failed(AppL10n tr, CourierStore store, Delivery d) {
    final DeliveryFail? fail = d.fail;
    final bool back = d.times.returnedAt != null;
    final bool lost = d.foodLostAt != null;
    return WaitBuilder(
      left: () {
        final Duration? left = back
            ? null
            : fail?.canReturnAt?.difference(store.now());
        return left != null && left > Duration.zero ? left : null;
      },
      builder: (BuildContext context, Duration? left) => _page(
        store: store,
        children: <Widget>[
          if (lost)
            _task(
              Icons.report_problem_outlined,
              tr.t('orders.lost'),
              key: const Key('detail-lost'),
              text: <String>[
                ?lostChargeText(tr, d),
                tr.t('orderDetail.lost.text'),
              ].join('\n'),
            )
          else
            _task(
              Icons.report_problem_outlined,
              tr.t(back ? 'orderDetail.returned' : 'orderDetail.failed'),
              key: back ? const Key('detail-returned') : null,
              text: tr.t(
                back ? 'orderDetail.returned.text' : 'orderDetail.failed.text',
              ),
            ),
          if (fail != null)
            WorkCard(
              title: tr.t('orderDetail.failed.why'),
              children: <Widget>[
                Text(
                  <String>[
                    failReasonText(tr, fail.reason),
                    if (fail.failedAt != null) formatTime(fail.failedAt),
                  ].join(', '),
                  style: RzType.headline,
                ),
                if (fail.note != null) Text(fail.note!, style: RzType.body),
              ],
            ),
          // Only for what the server knows of already
          if (store.pendingFor(_uuid).isEmpty) ResolveFailure(delivery: d),
          if (!back) _branch(tr, d, big: left == null),
          if (!back) _customer(tr, store, d),
          if (!back) MoneyBlock.of(d),
        ],
        bar: back
            ? _back(tr)
            : ActionBar(
                hint: left == null
                    ? null
                    : tr.t('orderDetail.return.wait', <String, Object?>{
                        'time': waitLabel(left),
                      }),
                label: tr.t('orderDetail.return'),
                icon: Icons.storefront,
                busy: _busy,
                onMain: left == null ? _returned : null,
                lessLabel: tr.t('orderDetail.customerBack'),
                onLess: _deliver,
              ),
      ),
    );
  }

  Widget _bringBack(AppL10n tr, CourierStore store, Delivery d) => _page(
    store: store,
    children: <Widget>[
      _task(
        Icons.block,
        tr.t('orderDetail.canceled'),
        text: tr.t('orderDetail.canceled.text'),
        danger: true,
      ),
      _branch(tr, d, big: true),
      _items(tr, d),
    ],
    bar: ActionBar(
      label: tr.t('orderDetail.return'),
      icon: Icons.storefront,
      busy: _busy,
      onMain: _returned,
    ),
  );

  Widget _givingAway(AppL10n tr, CourierStore store, Delivery d) {
    final DeliveryHandover other = d.handover!;
    final String? phone = other.phone;
    return _page(
      store: store,
      children: <Widget>[
        _task(
          Icons.sync_alt,
          tr.t('orderDetail.giveAway', <String, Object?>{
            'name': other.name ?? tr.t('orderDetail.otherCourier'),
          }),
          text: tr.t('orderDetail.giveAway.text'),
        ),
        _person(tr, other, call: false),
        _items(tr, d),
      ],
      bar: phone == null
          ? _back(tr)
          : ActionBar(
              label: tr.t('orderDetail.callCourier'),
              icon: Icons.call,
              onMain: () => unawaited(openCall(context, phone)),
            ),
    );
  }

  Widget _done(AppL10n tr, CourierStore store, Delivery d) {
    final bool delivered = d.state == DeliveryState.delivered;
    final bool good =
        delivered || (d.times.returnedAt != null && d.foodLostAt == null);
    final String? charged = lostChargeText(tr, d);
    // Known once the server has taken the delivery
    final String? earned = store.isFleet || (delivered && store.cash != null)
        ? store.earnedWith(d.uuid) ?? d.earning
        : null;
    return _page(
      store: store,
      children: <Widget>[
        _task(
          good ? Icons.check_circle : Icons.cancel_outlined,
          _doneText(tr, d),
          key: const Key('detail-done'),
          text: delivered && d.payment.collectsCash
              ? tr.t('orderDetail.done.cash', <String, Object?>{
                  'sum': moneyText(tr, d.payment.cashToCollect),
                })
              : null,
          good: good,
        ),
        if (charged != null)
          WorkCard(
            key: const Key('detail-lost-charged'),
            children: <Widget>[Text(charged, style: RzType.body)],
          ),
        if (earned != null)
          WorkCard(
            key: const Key('detail-earned'),
            title: tr.t('orderDetail.done.earned'),
            children: <Widget>[
              Text(moneyText(tr, earned), style: RzType.title),
            ],
          ),
      ],
      bar: _back(tr),
    );
  }

  static String _doneText(AppL10n tr, Delivery d) =>
      d.state == DeliveryState.delivered
      ? tr.t('orderDetail.done.delivered')
      : tr.t(
          d.foodLostAt != null
              ? 'orders.lost'
              : d.times.returnedAt != null
              ? 'orderDetail.done.returned'
              : 'orderDetail.done.canceled',
        );

  // --- the parts ---------------------------------------------------------------------------------------------------

  /// What to do now, in one sentence.
  Widget _task(
    IconData icon,
    String title, {
    Key? key,
    String? text,
    bool danger = false,
    bool good = false,
  }) {
    final RzColors c = context.rz;
    final (Color back, Color front) = danger
        ? (c.danger, c.onDanger)
        : good
        ? (c.success, c.onSuccess)
        : (c.brandSoft, c.brandSoftFg);
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        key: key,
        decoration: BoxDecoration(
          color: back,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Icon(icon, size: 30, color: front),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 4,
                  children: <Widget>[
                    Text(title, style: RzType.title.copyWith(color: front)),
                    if (text != null)
                      Text(text, style: RzType.body.copyWith(color: front)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tool({
    required Key key,
    required IconData icon,
    required String label,
    required VoidCallback onPressed,
  }) => OutlinedButton.icon(
    key: key,
    onPressed: onPressed,
    style: OutlinedButton.styleFrom(
      minimumSize: const Size.fromHeight(56),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      textStyle: RzType.headline,
      foregroundColor: context.rz.fg,
    ),
    icon: Icon(icon),
    label: Text(label, textAlign: TextAlign.center),
  );

  Widget _branch(AppL10n tr, Delivery d, {bool big = false}) {
    final DeliveryPickup p = d.pickup;
    final NavTarget target = NavTarget(
      lat: p.lat,
      lng: p.lng,
      address: p.address ?? '',
    );
    return WorkCard(
      title: tr.t('orderDetail.branch'),
      children: <Widget>[
        if (d.storeName != null)
          Text(
            d.storeName!,
            key: const Key('detail-store'),
            style: big ? RzType.display : RzType.title,
          ),
        Text(p.branchName, style: big ? RzType.title : RzType.headline),
        if (p.address != null)
          Text(p.address!, style: big ? RzType.headline : RzType.body),
        if (big && target.usable) ...<Widget>[
          const SizedBox(height: 10),
          _tool(
            key: const Key('detail-nav-branch'),
            icon: Icons.navigation_outlined,
            label: tr.t('orderDetail.navigate'),
            onPressed: () => unawaited(openNavigation(context, target)),
          ),
        ],
        if (p.phone != null) ...<Widget>[
          const SizedBox(height: 10),
          _tool(
            key: const Key('detail-call-store'),
            icon: Icons.call_outlined,
            label: tr.t('orderDetail.callStore'),
            onPressed: () => unawaited(openCall(context, p.phone!)),
          ),
        ],
      ],
    );
  }

  /// The address and the customer, as far as the server gives them.
  Widget _customer(
    AppL10n tr,
    CourierStore store,
    Delivery d, {
    bool big = false,
  }) {
    final DeliveryDropoff? to = d.dropoff;
    final DeliveryCustomer? who = d.customer;
    if (to == null && who == null) return const SizedBox.shrink();
    final RzColors c = context.rz;
    final String door = to == null ? '' : doorText(tr, to);
    final NavTarget? target = to == null
        ? null
        : NavTarget(lat: to.lat, lng: to.lng, address: to.address);
    return WorkCard(
      title: tr.t('orderDetail.customer'),
      children: <Widget>[
        if (to != null && to.address.isNotEmpty)
          Text(to.address, style: big ? RzType.title : RzType.headline),
        if (door.isNotEmpty)
          Text(door, style: big ? RzType.title : RzType.headline),
        if (to?.note != null)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(Icons.chat_bubble_outline, size: 22, color: c.fgMuted),
                const SizedBox(width: 8),
                Expanded(child: Text(to!.note!, style: RzType.headline)),
              ],
            ),
          ),
        if (who?.firstName != null)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(who!.firstName!, style: RzType.headline),
          ),
        // To the customer only once the food is here
        if (big && target != null && target.usable) ...<Widget>[
          const SizedBox(height: 10),
          _tool(
            key: const Key('detail-nav'),
            icon: Icons.navigation_outlined,
            label: tr.t('orderDetail.navigate'),
            onPressed: () => unawaited(openNavigation(context, target)),
          ),
        ],
        if (who?.phone != null) ...<Widget>[
          const SizedBox(height: 10),
          _tool(
            key: const Key('detail-call'),
            icon: Icons.call_outlined,
            label: tr.t('orderDetail.callCustomer'),
            onPressed: () => unawaited(_callCustomer(store, who!.phone!)),
          ),
        ],
      ],
    );
  }

  Widget _person(AppL10n tr, DeliveryHandover other, {required bool call}) =>
      WorkCard(
        title: tr.t('orderDetail.otherCourier'),
        children: <Widget>[
          if (other.name != null) Text(other.name!, style: RzType.title),
          if (call && other.phone != null) ...<Widget>[
            const SizedBox(height: 10),
            _tool(
              key: const Key('detail-call-courier'),
              icon: Icons.call_outlined,
              label: tr.t('orderDetail.callCourier'),
              onPressed: () => unawaited(openCall(context, other.phone!)),
            ),
          ],
        ],
      );

  Widget _items(AppL10n tr, Delivery d) {
    if (d.items.isEmpty) return const SizedBox.shrink();
    final RzColors c = context.rz;
    return WorkCard(
      title: tr.t('orderDetail.items'),
      children: <Widget>[
        for (final DeliveryItem i in d.items)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                SizedBox(
                  width: 44,
                  child: Text('${i.quantity} ×', style: RzType.headline),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(i.name, style: RzType.headline),
                      if (i.note != null)
                        Text(
                          i.note!,
                          style: RzType.body.copyWith(color: c.fgMuted),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
