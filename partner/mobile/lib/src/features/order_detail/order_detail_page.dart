import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../orders/order_news.dart';
import '../orders/order_widgets.dart';
import '../orders/order_words.dart';
import 'order_actions.dart';
import 'order_sections.dart';

/// Opens another page for the order, until it is closed. How it ended is told through [OrderNews].
typedef OrderErrand = Future<void> Function(BuildContext context, String uuid);

/// One order: what it is, and the one next thing to do with it at the bottom, within the thumb's reach.
class OrderDetailPage extends StatefulWidget {
  const OrderDetailPage({
    super.key,
    required this.data,
    required this.uuid,
    required this.onCancel,
    required this.onCourier,
    required this.open,
  });

  final PartnerData data;
  final String uuid;

  /// Rejecting a new order and cancelling an accepted one.
  final OrderErrand onCancel;
  final OrderErrand onCourier;
  final OpenLink open;

  @override
  State<OrderDetailPage> createState() => _OrderDetailPageState();
}

enum _Say { nothing, accept, error, note }

class _OrderDetailPageState extends State<OrderDetailPage> {
  late final OrderWatch _watch;
  late final StreamSubscription<void> _sub;

  AcceptRun? _run;
  AcceptResult? _accepted;
  PartnerException? _error;
  OrderNote? _note;
  _Say _say = _Say.nothing;

  /// The status [_say] speaks of, and whether the order was seen in it since: once it has another one, what was said is
  /// over. `null`: it is about no status.
  String? _about;
  bool _aboutSeen = false;

  /// What the buttons were for when they were drawn last.
  String? _offered;
  final PressGuard _guard = PressGuard();
  late final OrderNewsReader _reader = OrderNewsReader(
    uuid: widget.uuid,
    isOpen: () => mounted && (_route?.isActive ?? true),
    onNote: _read,
  );
  ModalRoute<Object?>? _route;

  /// A step is on its way to the server. Set before anything is awaited: a second tap finds it.
  bool _sending = false;

  /// The page of an errand (cancelling, choosing a courier) is open.
  bool _away = false;
  bool _checking = false;

  OrdersRepository get _orders => widget.data.orders;
  OrderNews get _news => OrderNews.of(widget.data);

  @override
  void initState() {
    super.initState();
    _watch = _orders.watch(widget.uuid);
    _sub = _watch.changes.listen((_) => _changed());
    _news.open(_reader);
    // Pressed before, on this screen or another one, and still without an answer
    if (_orders.accepting(widget.uuid) case final AcceptRun run) _follow(run);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _route = ModalRoute.of(context);
  }

  @override
  void dispose() {
    unawaited(_sub.cancel());
    _news.close(_reader);
    _guard.dispose();
    _watch.close();
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    final AcceptRun? run = _orders.accepting(widget.uuid);
    if (run != null && !identical(run, _run)) _follow(run);
    // "Nobody knows" ends when a read shows it
    if (_say == _Say.accept &&
        _accepted?.outcome == AcceptOutcome.unknown &&
        _watch.order?.isNew == false) {
      _say = _Say.nothing;
    }
    final String? now = _watch.order?.statusCode;
    if (_about != null && now == _about) {
      _aboutSeen = true;
    } else if (_about != null && now != null && _aboutSeen) {
      _speak(_Say.nothing);
    }
    setState(() {});
  }

  /// [about]: the status that is spoken of.
  void _speak(_Say say, {String? about}) {
    _say = say;
    _about = about;
    _aboutSeen = about != null && _watch.order?.statusCode == about;
  }

  void _read(OrderNote note) {
    if (!mounted) return;
    setState(() {
      _note = note;
      _speak(
        _Say.note,
        about: note.tone == NoticeTone.success
            ? _watch.order?.statusCode
            : null,
      );
    });
  }

  void _follow(AcceptRun run) {
    _run = run;
    _speak(_Say.nothing);
    unawaited(
      run.result.then((AcceptResult r) {
        if (!mounted || !identical(run, _run)) return;
        setState(() {
          _run = null;
          _accepted = r;
          _speak(
            _Say.accept,
            about: switch (r.outcome) {
              AcceptOutcome.done ||
              AcceptOutcome.byOther ||
              AcceptOutcome.cancelled => r.status,
              _ => null,
            },
          );
        });
      }),
    );
  }

  void _accept() {
    if (_run != null || _sending || _away) return;
    // The data layer sends it for a minute; a second press gets the run that is under way
    final AcceptRun run = _orders.accept(widget.uuid);
    _news.follow(run, code: _watch.order?.shortCode ?? '');
    setState(() => _follow(run));
  }

  Future<void> _step(OrderStatus to) async {
    if (_sending || _away) return;
    final String? seen = _watch.order?.statusCode;
    _sending = true;
    setState(() => _speak(_Say.nothing));
    try {
      if (to == OrderStatus.delivered) {
        final AppL10n tr = context.tr;
        final bool sure = await askSure(
          context,
          title: tr.t('orderDetail.deliveredAsk'),
          text: tr.t('orderDetail.deliveredAsk.text'),
          yes: tr.t('orderDetail.deliveredYes'),
          no: tr.t('orderDetail.notYet'),
        );
        if (!sure) return;
        // It went on while the question was open: the answer was about another order than this one is now
        final PartnerOrder? now = _watch.order;
        if (now?.statusCode != seen) {
          throw PartnerException(
            failure: ApiFailure.refused,
            reason: PartnerRefusal.stale,
            data: <String, Object?>{'status': now?.statusCode},
          );
        }
      }
      await _orders.setStatus(widget.uuid, to);
    } on PartnerException catch (e) {
      _error = e;
      _speak(_Say.error, about: e.currentStatus);
    } finally {
      _sending = false;
      if (mounted) setState(() {});
    }
  }

  Future<void> _errand(OrderErrand errand) async {
    if (_away || _sending) return;
    _away = true;
    setState(() => _speak(_Say.nothing));
    try {
      await errand(context, widget.uuid);
    } finally {
      _away = false;
      if (mounted) setState(() {});
    }
  }

  Future<void> _check() async {
    if (_checking) return;
    setState(() => _checking = true);
    await widget.data.refresh();
    if (mounted) setState(() => _checking = false);
  }

  Future<void> _retry() async {
    try {
      await _orders.order(widget.uuid);
    } on PartnerException {
      // The watch shows it
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerOrder? order = _watch.order;
    return Scaffold(
      appBar: AppBar(
        title: Text(order?.shortCode ?? tr.t('orderDetail.title')),
      ),
      body: _body(tr, order),
    );
  }

  Widget _body(AppL10n tr, PartnerOrder? order) {
    if (_watch.missing) {
      return OrderClosedPanel(
        key: const Key('detail-missing'),
        title: tr.t('orderDetail.missing'),
        text: tr.t('orderDetail.missing.text'),
      );
    }
    final PartnerException? problem = _watch.problem;
    if (order == null) {
      return problem == null
          ? const LoadingPanel()
          : ReadFailedPanel(
              problem: problem,
              onRetry: () => unawaited(_retry()),
            );
    }
    // Without an answer to the list the order itself is not asked for: it is just as old
    final PartnerException? stale = problem ?? _orders.problem;
    return Column(
      children: <Widget>[
        Expanded(
          child: RefreshIndicator(
            onRefresh: widget.data.refresh,
            semanticsLabel: tr.t('orders.loading'),
            child: SingleChildScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: <Widget>[
                  if (stale != null)
                    OrderNotice(
                      key: const Key('detail-stale'),
                      tone: NoticeTone.warning,
                      text: isOffline(stale)
                          ? tr.t('orderDetail.offline')
                          : readErrorText(tr, stale),
                      actionLabel: tr.t('common.retry'),
                      onAction: () => unawaited(_check()),
                    ),
                  OrderSections(
                    order: order,
                    data: widget.data,
                    open: widget.open,
                  ),
                ],
              ),
            ),
          ),
        ),
        _bottom(tr, order),
      ],
    );
  }

  Widget _bottom(AppL10n tr, PartnerOrder order) {
    final OrderActions can = OrderActions.of(order, widget.data.session.can);
    final bool accepting = _run != null;
    final bool idle = !accepting && !_sending && !_away;
    final OrderStatus? step = can.step;
    // Cooked, and nobody to bring it: the courier is the next step
    final bool courierFirst = can.courier && step == null;
    final String courier = tr.t(
      order.courier == null ? 'orderDetail.assign' : 'orderDetail.assignOther',
    );
    // Another button under the finger than a moment ago
    final String offered = <String>[
      if (can.accept) 'accept',
      ?step?.wire,
      if (can.courier) 'courier',
      if (can.reject) 'reject',
      if (can.cancel) 'cancel',
    ].join(',');
    if (_offered != null && _offered != offered) _guard.close();
    _offered = offered;
    VoidCallback press(VoidCallback action) => () {
      if (!_guard.isClosed) action();
    };
    final VoidCallback assign = press(
      () => unawaited(_errand(widget.onCourier)),
    );
    final VoidCallback end = press(() => unawaited(_errand(widget.onCancel)));
    return BottomPanel(
      children: <Widget>[
        ?_notice(tr),
        if (accepting)
          TimeBuilder<bool>(
            value: () => (_run?.attempts ?? 0) > 1,
            builder: (BuildContext context, bool bad) => bad
                ? Text(
                    tr.t('orderDetail.acceptRetry'),
                    key: const Key('detail-accept-retry'),
                    textAlign: TextAlign.center,
                    style: RzType.body.copyWith(color: context.rz.fgMuted),
                  )
                : const SizedBox.shrink(),
          ),
        if (order.isPos && !order.isFinished)
          Text(
            tr.t('orderDetail.pos'),
            textAlign: TextAlign.center,
            style: RzType.footnote.copyWith(color: context.rz.fgMuted),
          )
        else if (step == OrderStatus.onTheWay &&
            (widget.data.session.bootstrap?.courierApp ?? false))
          Text(
            tr.t('orderDetail.courierDoesIt'),
            textAlign: TextAlign.center,
            style: RzType.footnote.copyWith(color: context.rz.fgMuted),
          ),
        if (can.accept)
          BusyButton(
            key: const Key('detail-accept'),
            icon: Icons.check,
            label: tr.t('orderDetail.accept'),
            busy: accepting,
            busyLabel: tr.t('orders.accepting'),
            onPressed: idle ? press(_accept) : null,
          ),
        if (step != null)
          BusyButton(
            key: Key('detail-step-${step.wire}'),
            label: tr.t('orderDetail.step.${step.wire}'),
            busy: _sending,
            onPressed: press(() => unawaited(_step(step))),
          )
        else if (courierFirst)
          BusyButton(
            key: const Key('detail-courier'),
            icon: Icons.pedal_bike,
            label: courier,
            onPressed: idle ? assign : null,
          ),
        if (can.reject || can.cancel || (can.courier && !courierFirst))
          Row(
            spacing: 10,
            children: <Widget>[
              if (can.courier && !courierFirst)
                Expanded(
                  child: BusyButton(
                    key: const Key('detail-courier'),
                    label: courier,
                    outlined: true,
                    onPressed: idle ? assign : null,
                  ),
                ),
              if (can.reject)
                Expanded(
                  child: BusyButton(
                    key: const Key('detail-reject'),
                    label: tr.t('orderDetail.reject'),
                    outlined: true,
                    danger: true,
                    onPressed: idle ? end : null,
                  ),
                ),
              if (can.cancel)
                Expanded(
                  child: BusyButton(
                    key: const Key('detail-cancel'),
                    label: tr.t('orderDetail.cancel'),
                    outlined: true,
                    danger: true,
                    onPressed: idle ? end : null,
                  ),
                ),
            ],
          ),
      ],
    );
  }

  Widget? _notice(AppL10n tr) {
    const Key key = Key('detail-notice');
    switch (_say) {
      case _Say.nothing:
        return null;
      case _Say.note:
        return OrderNotice(key: key, tone: _note!.tone, text: _note!.text(tr));
      case _Say.error:
        return OrderNotice(
          key: key,
          tone: NoticeTone.warning,
          text: changeErrorText(tr, _error!),
        );
      case _Say.accept:
        final AcceptResult r = _accepted!;
        final bool unknown = r.outcome == AcceptOutcome.unknown;
        return OrderNotice(
          key: key,
          tone: acceptTone(r),
          text: acceptText(tr, r),
          actionLabel: unknown ? tr.t('orderDetail.check') : null,
          onAction: unknown && !_checking ? () => unawaited(_check()) : null,
        );
    }
  }
}
