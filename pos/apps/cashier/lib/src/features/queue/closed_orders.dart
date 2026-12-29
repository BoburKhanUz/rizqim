import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import '../billing/cashier_ui.dart';

/// Review L, finding 8: today's closed orders with a field for the number on the guest's receipt or talon; a tap opens
/// the bills (copy of the receipt, refund). The rows are built as they are scrolled to, so it is the last thing in the
/// page's scroll view. More than the server gives at once ([PosClosedOrders.cut]): a typed number is looked up there.
class ClosedOrdersCard extends StatefulWidget {
  const ClosedOrdersCard({
    super.key,
    required this.closed,
    required this.onChanged,
    this.autofocus = false,
  });

  final PosClosedOrders closed;

  /// An order was opened and may have changed (a refund, money taken).
  final Future<void> Function() onChanged;
  final bool autofocus;

  @override
  State<ClosedOrdersCard> createState() => _ClosedOrdersCardState();
}

class _ClosedOrdersCardState extends State<ClosedOrdersCard> {
  static const int _step = 30;
  static const Duration _typing = Duration(milliseconds: 350);

  final TextEditingController _number = TextEditingController();
  ScrollPosition? _scroll;
  Timer? _debounce;
  int _shown = _step;

  /// The server's answer for [_foundFor].
  PosClosedOrders? _found;
  String _foundFor = '';
  bool _asking = false;

  /// The question did not get through: only the loaded rows were searched.
  bool _notAsked = false;

  String get _key => PosOpenOrder.numberKey(_number.text);

  List<PosOpenOrder> get _rows {
    final PosClosedOrders? found = _found;
    final List<PosOpenOrder> here = widget.closed.byNumber(_number.text);
    if (_key.isEmpty || found == null || _foundFor != _key) return here;
    // An older server does not know the question and answers with its usual list: filtered here as well
    final List<PosOpenOrder> there = found.byNumber(_number.text);
    final Set<String> known = <String>{
      for (final PosOpenOrder o in there) o.uuid,
    };
    return PosClosedOrders(
      orders: <PosOpenOrder>[
        ...there,
        for (final PosOpenOrder o in here)
          if (!known.contains(o.uuid)) o,
      ],
    ).byNumber(_number.text);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final ScrollPosition? p = Scrollable.maybeOf(context)?.position;
    if (p == _scroll) return;
    _scroll?.removeListener(_grow);
    _scroll = p?..addListener(_grow);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll?.removeListener(_grow);
    _number.dispose();
    super.dispose();
  }

  void _grow() {
    final ScrollPosition? p = _scroll;
    if (!mounted || p == null || !p.hasContentDimensions) return;
    if (p.extentAfter < 800 && _shown < _rows.length) {
      setState(() => _shown += _step);
    }
  }

  void _typed(String _) {
    _debounce?.cancel();
    setState(() {
      _shown = _step;
      _notAsked = false;
      _asking = false;
    });
    if (_key.isEmpty || !widget.closed.cut) return;
    _debounce = Timer(_typing, () => unawaited(_ask()));
  }

  Future<void> _ask() async {
    final String key = _key;
    final PosScope scope = PosScope.of(context);
    setState(() => _asking = true);
    PosClosedOrders? answer;
    try {
      answer = await scope.data.orders.closedToday(
        number: key,
        branchId: scope.session.branchId,
      );
    } on PosException {
      // Said under the field; the loaded rows are searched anyway
    }
    if (!mounted || key != _key) return;
    setState(() {
      _asking = false;
      _notAsked = answer == null || answer.held;
      if (answer != null && !answer.held) {
        _found = answer;
        _foundFor = key;
      }
    });
  }

  Future<void> _open(PosOpenOrder o) async {
    final PosOffline? offline = PosScope.of(context).data.offline;
    if (o.tillPayable && (offline?.active ?? false)) {
      await takeOnlineMoney(context, o.uuid);
      return;
    }
    if (offline != null && offline.active && !offline.holdsReceiptOf(o.uuid)) {
      showPosMessage(
        context,
        "Bu buyurtmaning cheki shu kassada saqlanmagan: uni internet tiklangach oching.",
      );
      return;
    }
    await CashierRoutes.openBilling<void>(context, orderUuid: o.uuid);
    if (mounted) await widget.onChanged();
  }

  String _heldText(PosClosedOrders closed) {
    final DateTime? at = closed.takenAt;
    return at == null
        ? "Internet yo'q: faqat shu kassada yopilgan buyurtmalar ko'rinadi."
        : "Internet yo'q: kassada saqlangan ro'yxat (${hm(at)} holati). Boshqa kassa keyin yopganlari yo'q.";
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosClosedOrders closed = widget.closed;
    final List<PosOpenOrder> rows = _rows;
    final bool searching = _key.isNotEmpty;
    // A list that does not fill the page is never scrolled: the next rows come at once
    if (_shown < rows.length) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _grow());
    }
    return PosCard(
      title: 'Bugun yopilgan (${closed.orders.length}${closed.cut ? '+' : ''})',
      trailing: Text(
        'Chek nusxasi, qaytarish va bekor qilish',
        style: RzType.footnote.copyWith(color: c.fgMuted),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (closed.held) ...<Widget>[
            NoticeBanner(
              key: const ValueKey<String>('closed-held'),
              message: _heldText(closed),
              icon: Icons.cloud_off_rounded,
            ),
            const SizedBox(height: 12),
          ],
          TextField(
            key: const ValueKey<String>('closed-number'),
            controller: _number,
            autofocus: widget.autofocus,
            autocorrect: false,
            enableSuggestions: false,
            textInputAction: TextInputAction.search,
            onChanged: _typed,
            decoration: InputDecoration(
              labelText: 'Chek yoki talondagi raqam',
              prefixIcon: const Icon(Icons.search_rounded),
              suffixIcon: _asking
                  ? const Padding(
                      padding: EdgeInsets.all(12),
                      child: SizedBox.square(
                        dimension: 20,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      ),
                    )
                  : _number.text.isEmpty
                  ? null
                  : IconButton(
                      tooltip: 'Tozalash',
                      icon: const Icon(Icons.close_rounded),
                      onPressed: () {
                        _number.clear();
                        _typed('');
                      },
                    ),
              border: const OutlineInputBorder(),
              isDense: true,
            ),
          ),
          const SizedBox(height: 8),
          if (_notAsked)
            _note(
              c,
              "Serverdan so'rab bo'lmadi: faqat yuklangan buyurtmalardan qidirildi.",
            ),
          if (rows.isEmpty && !_asking)
            _note(
              c,
              searching
                  ? 'Bugun yopilganlar orasida bunday raqam topilmadi.'
                  : "Bugun yopilgan buyurtma yo'q.",
            ),
          for (final PosOpenOrder o in rows.take(_shown)) _row(c, o),
          if (!searching && closed.cut && _shown >= rows.length)
            _note(
              c,
              "Oxirgi ${closed.orders.length} tasi ko'rsatildi. Oldingisini raqami bilan qidiring.",
            ),
        ],
      ),
    );
  }

  Widget _note(RzColors c, String text) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 12),
    child: Text(text, style: RzType.body.copyWith(color: c.fgMuted)),
  );

  Widget _row(RzColors c, PosOpenOrder o) => ListTile(
    key: ValueKey<String>('finished-${o.uuid}'),
    contentPadding: const EdgeInsets.symmetric(horizontal: 4),
    leading: Icon(
      o.status == 'canceled'
          ? Icons.cancel_outlined
          : Icons.check_circle_outline_rounded,
      color: o.status == 'canceled' ? c.fgMuted : c.successSoftFg,
    ),
    title: Text(closedPlace(o), style: RzType.body.copyWith(color: c.fg)),
    subtitle: Text(
      <String>[
        if (o.queueNumber != null) 'talon ${o.queueNumber}',
        if (o.shortCode != null) '#${o.shortCode}',
        if (o.localNumber != null && o.localNumber != o.shortCode)
          '#${o.localNumber}',
        if (o.closedAt != null) 'yopildi ${hm(o.closedAt!)}',
        if (o.tillRefundDue case final PosMoney due)
          'bekor qilingan, mijozga ${due.format()} qaytaring',
      ].join(' · '),
      style: RzType.footnote.copyWith(color: c.fgMuted),
    ),
    // P3-37: a fully refunded order may be cancelled from its bill screen
    trailing: Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        if (o.tillRefundDue != null)
          const TonePill(
            label: 'Pul qaytarilmagan',
            tone: StatusTone.danger,
            icon: Icons.undo_rounded,
          )
        else if (o.status == 'canceled')
          const TonePill(label: 'Bekor qilingan', tone: StatusTone.neutral)
        else if (o.tillPayable)
          const TonePill(
            label: 'Puli olinmagan',
            tone: StatusTone.warning,
            icon: Icons.payments_outlined,
          )
        else if (o.paymentStatus == 'refunded')
          const TonePill(
            label: 'Pul qaytarilgan',
            tone: StatusTone.warning,
            icon: Icons.undo_rounded,
          ),
        const SizedBox(width: 8),
        Text(o.totalPrice.format(), style: RzType.body.copyWith(color: c.fg)),
      ],
    ),
    onTap: () => unawaited(_open(o)),
  );
}

/// Where a closed order was: its table, else what it was.
String closedPlace(PosOpenOrder o) =>
    o.table?.name ??
    o.tableRef ??
    (o.channel == 'pos_takeaway' ? 'Olib ketish' : channelLabel(o.channel));

/// The same list as a page of its own (the counter till, where there is no queue section beside the sale).
class ClosedOrdersPage extends StatefulWidget {
  const ClosedOrdersPage({super.key});

  @override
  State<ClosedOrdersPage> createState() => _ClosedOrdersPageState();
}

class _ClosedOrdersPageState extends State<ClosedOrdersPage>
    with RefreshingState {
  PosClosedOrders? _closed;
  PosException? _error;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    startRefreshing(
      PosScope.of(context).realtime,
      filter: (PosEvent e) => e is PosOrderEvent || e is PosOrderBillChanged,
    );
    unawaited(refresh());
  }

  @override
  Future<void> refresh() async {
    final PosScope scope = PosScope.of(context);
    try {
      final PosClosedOrders closed = await scope.data.orders.closedToday(
        branchId: scope.session.branchId,
      );
      if (!mounted) return;
      setState(() {
        _closed = closed;
        _error = null;
      });
    } on PosException catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final PosClosedOrders? closed = _closed;
    return Scaffold(
      backgroundColor: context.rz.page,
      appBar: AppBar(title: const Text('Bugun yopilgan buyurtmalar')),
      body: closed == null
          ? _error == null
                ? const LoadingBox()
                : Padding(
                    padding: const EdgeInsets.all(24),
                    child: InlineError(
                      message: _error!.isNetworkError
                          ? "Aloqa yo'q: ro'yxatni yuklab bo'lmadi."
                          : _error!.message,
                      onRetry: () => unawaited(refresh()),
                    ),
                  )
          : ListView(
              padding: const EdgeInsets.all(16),
              children: <Widget>[
                ClosedOrdersCard(
                  closed: closed,
                  onChanged: refresh,
                  autofocus: true,
                ),
              ],
            ),
    );
  }
}
