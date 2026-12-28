import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../cancel/choice_row.dart';
import '../orders/order_news.dart';
import '../orders/order_widgets.dart';
import '../orders/order_words.dart';

/// Gives the order to one of the people the server lists for its branch, or to another one.
class CourierPage extends StatefulWidget {
  const CourierPage({super.key, required this.data, required this.uuid});

  final PartnerData data;
  final String uuid;

  @override
  State<CourierPage> createState() => _CourierPageState();
}

class _CourierPageState extends State<CourierPage> {
  late final OrderWatch _watch;
  late final StreamSubscription<void> _sub;

  List<CourierOption>? _couriers;
  PartnerException? _problem;
  bool _reading = false;
  int? _chosen;

  /// Set before anything is awaited: a second press finds it.
  bool _sending = false;
  PartnerException? _error;

  /// Of this page: the person may have left it, or something may lie over it, when the answer comes.
  ModalRoute<Object?>? _route;

  OrdersRepository get _orders => widget.data.orders;

  @override
  void initState() {
    super.initState();
    _watch = _orders.watch(widget.uuid);
    _sub = _watch.changes.listen((_) => _changed());
    _changed();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _route = ModalRoute.of(context);
  }

  @override
  void dispose() {
    unawaited(_sub.cancel());
    _watch.close();
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    if (_couriers == null && _problem == null) unawaited(_read());
    setState(() {});
  }

  /// The couriers of the order's own branch, so the order has to be known first.
  Future<void> _read() async {
    final PartnerOrder? order = _watch.order;
    if (_reading || order == null) return;
    _reading = true;
    try {
      _couriers = await _orders.couriers(branchId: order.branchId);
      _problem = null;
    } on PartnerException catch (e) {
      _problem = e;
    }
    _reading = false;
    if (mounted) setState(() {});
  }

  Future<void> _send() async {
    final int? courier = _chosen;
    if (_sending || courier == null) return;
    final OrderNews news = OrderNews.of(widget.data);
    final String code = _watch.order?.shortCode ?? '';
    void tell(NoticeTone tone, String Function(AppL10n tr) text) => news.tell(
      OrderNote(uuid: widget.uuid, code: code, tone: tone, text: text),
    );
    _sending = true;
    setState(() => _error = null);
    try {
      await _orders.assignCourier(widget.uuid, courierId: courier);
      closeRoute(_route);
      tell(NoticeTone.success, (AppL10n tr) => tr.t('courier.done'));
    } on PartnerException catch (e) {
      // Left before the answer: whoever pressed it must not believe that it was done
      if (!(_route?.isActive ?? false)) {
        tell(
          NoticeTone.warning,
          (AppL10n tr) => tr.t('courier.failed', <String, Object?>{
            'text': changeErrorText(tr, e),
          }),
        );
      }
      if (!mounted) return;
      setState(() {
        _sending = false;
        _error = e;
      });
      // Without an answer it may have happened: the order tells
      if (e.isTransient) unawaited(widget.data.refresh());
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Scaffold(
      appBar: AppBar(
        toolbarHeight: OrderTitle.barHeight(context),
        title: OrderTitle(
          title: tr.t('courier.title'),
          code: _watch.order?.shortCode,
        ),
      ),
      body: _body(tr),
    );
  }

  Widget _body(AppL10n tr) {
    final PartnerOrder? order = _watch.order;
    if (_watch.missing) {
      return OrderClosedPanel(title: tr.t('orders.error.gone'));
    }
    if (order != null && !order.canAssignCourier && !_sending) {
      return OrderClosedPanel(
        key: const Key('courier-too-late'),
        title: tr.t('courier.tooLate', <String, Object?>{
          'status': orderStatusWord(tr, order),
        }),
      );
    }
    final PartnerException? problem = order == null ? _watch.problem : _problem;
    if (problem != null) {
      return ReadFailedPanel(
        problem: problem,
        onRetry: () {
          setState(() => _problem = null);
          unawaited(order == null ? widget.data.refresh() : _read());
        },
      );
    }
    final List<CourierOption>? couriers = _couriers;
    if (order == null || couriers == null) return const LoadingPanel();
    if (couriers.isEmpty) {
      return OrderClosedPanel(
        icon: Icons.pedal_bike,
        title: tr.t('courier.none'),
        text: tr.t('courier.none.text'),
      );
    }
    final List<CourierOption> fleet = <CourierOption>[
      for (final CourierOption c in couriers)
        if (c.courierType == 'fleet') c,
    ];
    final List<CourierOption> own = <CourierOption>[
      for (final CourierOption c in couriers)
        if (c.courierType != 'fleet') c,
    ];
    return Column(
      children: <Widget>[
        Expanded(
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: <Widget>[
              // Named only when there are both: one list needs no headings
              if (fleet.isNotEmpty) _Heading(tr.t('courier.own')),
              for (final CourierOption c in own) _row(tr, order, c),
              if (fleet.isNotEmpty) _Heading(tr.t('courier.fleet')),
              for (final CourierOption c in fleet) _row(tr, order, c),
            ],
          ),
        ),
        BottomPanel(
          children: <Widget>[
            if (_error != null)
              OrderNotice(
                key: const Key('courier-error'),
                tone: NoticeTone.danger,
                text: changeErrorText(tr, _error!),
              ),
            BusyButton(
              key: const Key('courier-send'),
              label: tr.t('courier.send'),
              busy: _sending,
              onPressed: _chosen == null ? null : () => unawaited(_send()),
            ),
          ],
        ),
      ],
    );
  }

  Widget _row(AppL10n tr, PartnerOrder order, CourierOption c) => ChoiceRow(
    key: Key('courier-row-${c.id}'),
    text: c.name,
    note: c.id == order.courier?.id ? tr.t('courier.current') : c.phone,
    chosen: _chosen == c.id,
    onTap: _sending ? null : () => setState(() => _chosen = c.id),
  );
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 8, bottom: 4),
    child: Semantics(
      header: true,
      child: Text(
        text,
        style: RzType.footnote.copyWith(color: context.rz.fgMuted),
      ),
    ),
  );
}
