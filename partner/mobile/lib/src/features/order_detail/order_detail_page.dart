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

  /// What the order is while [_say] is true of it, and whether it was seen so since: once it is not so any more, what
  /// was said is over. `null`: it is about no state.
  bool Function(PartnerOrder o)? _about;
  bool _aboutSeen = false;

  /// What is known of the order. What is said stands on top of it when the text is large ([isTight]).
  final ScrollController _scroll = ScrollController();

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
    _scroll.dispose();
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
    final PartnerOrder? now = _watch.order;
    if (_about case final bool Function(PartnerOrder o) about
        when now != null) {
      if (about(now)) {
        _aboutSeen = true;
      } else if (_aboutSeen) {
        _speak(_Say.nothing);
      }
    }
    setState(() {});
  }

  /// [about]: what the order is while this is true of it.
  void _speak(_Say say, {bool Function(PartnerOrder o)? about}) {
    _say = say;
    _about = about;
    final PartnerOrder? now = _watch.order;
    _aboutSeen = about != null && now != null && about(now);
    if (say == _Say.nothing) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_scroll.hasClients || !isTight(context)) return;
      if (_scroll.offset > 0) _scroll.jumpTo(0);
    });
  }

  static bool Function(PartnerOrder o)? _inStatus(String? status) =>
      status == null ? null : (PartnerOrder o) => o.statusCode == status;

  /// While a refusal is true: a courier who has to pay in first is told of until the order goes on or is another's.
  static bool Function(PartnerOrder o)? _whileRefused(
    PartnerException e,
    String? seen,
  ) => e.reason != PartnerRefusal.cashLimit
      ? _inStatus(e.currentStatus)
      : (PartnerOrder o) => e.assignFirst
            ? o.courier == null && !o.isFinished
            : o.statusCode == seen &&
                  (e.courierId == null || o.courier?.id == e.courierId);

  void _read(OrderNote note) {
    if (!mounted) return;
    setState(() {
      _note = note;
      _speak(
        _Say.note,
        about: note.tone == NoticeTone.success
            ? _inStatus(_watch.order?.statusCode)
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
              AcceptOutcome.cancelled => _inStatus(r.status),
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
    final bool alone = _watch.order?.courier == null;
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
      final PartnerOrder after = await _orders.setStatus(widget.uuid, to);
      final OrderCourier? taker = after.courier;
      // Two people set out with it: the server leaves it with the first
      if (to == OrderStatus.onTheWay &&
          alone &&
          taker != null &&
          taker.id != widget.data.session.bootstrap?.userId) {
        _note = OrderNote(
          uuid: widget.uuid,
          code: after.shortCode,
          tone: NoticeTone.warning,
          text: (AppL10n tr) => tr.t('orderDetail.takenBy', <String, Object?>{
            'name': taker.name,
          }),
        );
        _speak(_Say.note, about: _inStatus(after.statusCode));
      }
    } on PartnerException catch (e) {
      _error = e;
      _speak(_Say.error, about: _whileRefused(e, seen));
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
    final bool tight = isTight(context);
    final List<Widget> said = _said(tr, order);
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) => Column(
        children: <Widget>[
          Expanded(
            child: RefreshIndicator(
              onRefresh: widget.data.refresh,
              semanticsLabel: tr.t('orders.loading'),
              child: SingleChildScrollView(
                controller: _scroll,
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: <Widget>[
                    // Over the buttons large text would leave no room for them
                    if (tight) ...said,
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
          // Something of the order always stays on the screen
          ConstrainedBox(
            constraints: BoxConstraints(maxHeight: box.maxHeight * 0.8),
            child: tight
                // Buttons of several lines each, on a low screen
                ? SingleChildScrollView(
                    child: _bottom(tr, order, said: const <Widget>[]),
                  )
                : _bottom(tr, order, said: said),
          ),
        ],
      ),
    );
  }

  OrderActions _can(PartnerOrder order) =>
      OrderActions.of(order, widget.data.session.can);

  /// What there is to read before a button is pressed.
  List<Widget> _said(AppL10n tr, PartnerOrder order) => <Widget>[
    ?_notice(tr),
    if (_run != null)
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
    else if (_can(order).step == OrderStatus.onTheWay && order.courier == null)
      Text(
        tr.t('orderDetail.youCarry'),
        key: const Key('detail-you-carry'),
        textAlign: TextAlign.center,
        style: RzType.footnote.copyWith(color: context.rz.fgMuted),
      )
    else if (_can(order).step == OrderStatus.onTheWay &&
        (widget.data.session.bootstrap?.courierApp ?? false))
      Text(
        tr.t('orderDetail.courierDoesIt'),
        textAlign: TextAlign.center,
        style: RzType.footnote.copyWith(color: context.rz.fgMuted),
      ),
  ];

  /// The buttons, under [said]. In a box of a known height.
  Widget _bottom(AppL10n tr, PartnerOrder order, {required List<Widget> said}) {
    final OrderActions can = _can(order);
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
    final List<Widget> others = <Widget>[
      if (can.courier && !courierFirst)
        BusyButton(
          key: const Key('detail-courier'),
          label: courier,
          outlined: true,
          onPressed: idle ? assign : null,
        ),
      if (can.reject)
        BusyButton(
          key: const Key('detail-reject'),
          label: tr.t('orderDetail.reject'),
          outlined: true,
          danger: true,
          onPressed: idle ? end : null,
        ),
      if (can.cancel)
        BusyButton(
          key: const Key('detail-cancel'),
          label: tr.t('orderDetail.cancel'),
          outlined: true,
          danger: true,
          onPressed: idle ? end : null,
        ),
    ];
    return BottomPanel(
      children: <Widget>[
        // A long answer of the server scrolls: the buttons stay
        if (said.isNotEmpty)
          Flexible(
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: said,
              ),
            ),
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
        if (isTight(context))
          ...others
        else if (others.isNotEmpty)
          Row(
            spacing: 10,
            children: <Widget>[
              for (final Widget button in others) Expanded(child: button),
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
          text: changeErrorText(tr, _error!, order: _watch.order),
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
