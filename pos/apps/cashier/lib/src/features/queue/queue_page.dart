import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import '../billing/billing_page.dart';
import '../../printing/label_printing.dart';
import '../billing/cashier_ui.dart';
import '../billing/fiscal_words.dart';
import '../billing/receipts.dart' show madeElsewhere;
import '../billing/refund_dialog.dart';
import '../order/takeaway_widgets.dart' show pickupTimeLabel;
import '../settings/cashier_prefs.dart';
import 'closed_orders.dart';
import 'fiscal_manual_dialog.dart';
import 'kitchen_output_texts.dart';
import 'unseen_paid_orders.dart';

/// Barcha kanallar navbati (POS_SPEC 2.5; 13-ekranlar 5, 14): qabul kutayotgan Telegram va mobil buyurtmalar (ovoz —
/// onlayn to'langani uchun ham, u darhol ochiq buyurtmalarga tushadi; N daqiqadan oshsa ogohlantirish; qabul qilish yoki rad etish), "fiskal kutmoqda" ro'yxati (qayta urinish) va hamma
/// ochiq buyurtmalar (zal, olib ketish, onlayn). Real-time hodisa yoki polling bilan yangilanadi.
class QueuePage extends StatefulWidget {
  const QueuePage({super.key});

  @override
  State<QueuePage> createState() => _QueuePageState();
}

/// The payment methods whose payment accepts the order (backend `orders.online_payment_methods`).
const Set<String> _onlineMethods = <String>{
  'click',
  'payme',
  'paylov',
  'uzum',
  'paynet',
};

enum _Filter { all, hall, takeaway, online }

class _QueuePageState extends State<QueuePage> with RefreshingState {
  List<PosOnlineOrder> _pending = const <PosOnlineOrder>[];
  PosClosedOrders _finished = const PosClosedOrders();
  List<PosOpenOrder>? _open;
  PosException? _error;
  bool _started = false;
  bool _onlineAllowed = true;
  final Set<String> _seen = <String>{};
  final Set<String> _busy = <String>{};

  /// H2-P: "Ko'rdim" is done with for these, whatever a list read before the press still says.
  final Set<String> _alarmDone = <String>{};

  /// H2-P: "Ko'rdim" did not get through; it may be pressed again.
  final Set<String> _alarmLater = <String>{};
  bool _firstLoad = true;
  _Filter _filter = _Filter.all;
  Timer? _ticker;

  /// The bills of the orders in "Fiskal chek kutilmoqda": the list of open orders does not say whether the receipt was refused.
  /// Read again when the order or a receipt changes, and once a minute.
  final Map<String, ({int version, DateTime at, PosBilling billing})>
  _fiscalRead = <String, ({int version, DateTime at, PosBilling billing})>{};

  PosScope get _scope => PosScope.of(context);

  OnlineOrderRepository get _online => OnlineOrderRepository(_scope.data.http);

  late final CashierLabels _labels = CashierLabels(
    printing: _scope.printing,
    bootstrap: () => _scope.session.bootstrap,
    catalog: () => _scope.data.catalog.cached(PosChannel.takeaway),
    now: _scope.services.now,
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      unawaited(CashierPrefs.instance.load());
      startRefreshing(
        _scope.realtime,
        filter: (PosEvent e) {
          if (e is PosFiscalReceiptUpdated) _fiscalRead.clear();
          return e is PosOrderEvent ||
              e is PosOrderBillChanged ||
              e is PosOrderBillRequested ||
              e is PosFiscalReceiptUpdated ||
              e is PosOrderItemsChanged;
        },
      );
      // Kutish vaqti va ogohlantirish yangilanib turadi
      _ticker = Timer.periodic(const Duration(seconds: 30), (_) {
        if (mounted) setState(() {});
      });
      unawaited(refresh());
    }
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  @override
  Future<void> refresh() async {
    final int? branch = _scope.session.branchId;
    try {
      final List<PosOpenOrder> open = await _scope.data.orders.openOrders(
        branchId: branch,
      );
      List<PosOnlineOrder> pending = _pending;
      // Without internet the till's own orders are still shown; new online ones cannot be asked for
      if (_onlineAllowed && !(_scope.data.offline?.active ?? false)) {
        try {
          pending = await _online.pending(branchId: branch);
        } on PosForbidden {
          _onlineAllowed = false;
          pending = const <PosOnlineOrder>[];
        } on PosNotFound {
          // Server onlayn navbatni bermaydi: faqat POS buyurtmalari
          _onlineAllowed = false;
          pending = const <PosOnlineOrder>[];
        } on PosException catch (e) {
          if (e.isNetworkError) rethrow;
        }
      }
      PosClosedOrders finished = _finished;
      try {
        // P3-26: shu ish kunida yopilgan POS buyurtmalari (chek nusxasi va qaytarish)
        finished = await _scope.data.orders.closedToday(branchId: branch);
      } on PosException catch (e) {
        if (e.isNetworkError) rethrow;
      }
      if (!mounted) return;
      final bool fresh =
          pending.any((PosOnlineOrder o) => !_seen.contains(o.uuid)) ||
          open.any((PosOpenOrder o) => _justPaid(o) && !_seen.contains(o.uuid));
      if (fresh && !_firstLoad && CashierPrefs.instance.sound) {
        unawaited(SystemSound.play(SystemSoundType.alert));
      }
      // Every outside order of both lists: whichever it is read in next, it has been heard (or seen by whoever took it)
      _seen
        ..addAll(pending.map((PosOnlineOrder o) => o.uuid))
        ..addAll(
          open
              .where((PosOpenOrder o) => !o.isPos)
              .map((PosOpenOrder o) => o.uuid),
        );
      _firstLoad = false;
      setState(() {
        _open = open;
        _pending = pending;
        _finished = finished;
        _error = null;
      });
      await _readFiscal(open);
    } on PosException catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  /// Why the receipts did not come out ([_fiscalRead]). Never an error on the screen: the row then says what it said
  /// before.
  Future<void> _readFiscal(List<PosOpenOrder> open) async {
    final List<PosOpenOrder> waiting = <PosOpenOrder>[
      for (final PosOpenOrder o in open)
        if (o.fiscalPending) o,
    ];
    _fiscalRead.removeWhere(
      (String uuid, _) => !waiting.any((PosOpenOrder o) => o.uuid == uuid),
    );
    if (_scope.data.offline?.active ?? false) return;
    final DateTime now = _scope.services.now();
    for (final PosOpenOrder o in waiting.take(20)) {
      final ({int version, DateTime at, PosBilling billing})? read =
          _fiscalRead[o.uuid];
      if (read != null &&
          read.version == o.version &&
          now.difference(read.at).inSeconds < 60) {
        continue;
      }
      try {
        final PosBilling billing = await _scope.data.billing.bills(o.uuid);
        if (!mounted) return;
        setState(
          () => _fiscalRead[o.uuid] = (
            version: o.version,
            at: now,
            billing: billing,
          ),
        );
        // A server that does not tell a refusal: the others are not asked for either
        if (!_scope.data.billing.fiscalWaysOut &&
            billing.bills.any((PosBill b) => b.fiscal.receipt != null)) {
          return;
        }
      } on PosException {
        return;
      }
    }
  }

  List<PosBill> _waitingBills(PosOpenOrder o) => <PosBill>[
    for (final PosBill b
        in _fiscalRead[o.uuid]?.billing.bills ?? const <PosBill>[])
      if (b.awaitingReceipt && (b.fiscal.isPending || b.waysOut != null)) b,
  ];

  /// "Chek boshqa kassada chiqarilgan". The sale is finished by it; the paper the guest has is the other device's, so
  /// nothing is printed (a copy is under "Bugun yopilgan"). One the provider turned out to hold is printed as a late one.
  Future<void> _markByHand(PosOpenOrder o, PosBill bill) async {
    if (_scope.data.offline?.active ?? false) {
      showPosMessage(
        context,
        "Chekni qo'lda belgilash uchun internet kerak. Aloqa tiklangach bosing.",
      );
      return;
    }
    final FiscalManualOutcome? done = await showFiscalManualDialog(
      context,
      bill: bill,
      orderCode: o.shortCode,
    );
    if (!mounted) return;
    _fiscalRead.remove(o.uuid);
    if (done == FiscalManualOutcome.marked) {
      showPosMessage(
        context,
        "Chek qo'lda belgilandi. Rizqim bu chekni boshqa yubormaydi.",
      );
    } else if (done == FiscalManualOutcome.alreadyIssued) {
      await runGuarded(context, () async {
        final PosBill? now = (await _scope.data.billing.bills(o.uuid)).bills
            .where((PosBill b) => b.uuid == bill.uuid)
            .firstOrNull;
        if (!mounted) return;
        final PosFiscalReceiptDetail? receipt = now?.fiscal.receipt;
        if (now != null &&
            now.isPaid &&
            !(receipt != null && madeElsewhere(receipt))) {
          await printSale(context, now, null, listed: o);
          if (!mounted) return;
          showPosMessage(
            context,
            "Chek allaqachon ro'yxatdan o'tgan ekan: chop etildi.",
          );
        } else {
          showPosMessage(context, "Chek allaqachon ro'yxatdan o'tgan.");
        }
      });
    }
    if (mounted) await refresh();
  }

  /// Paid online: the payment itself accepts such an order, so it is never in "new" and nobody has looked at it yet. A
  /// cash one gets here only by somebody's hand, and one already cooked and ready needs no sound.
  static bool _justPaid(PosOpenOrder o) {
    final PosOnlineOrder? online = o.online;
    return !o.isPos &&
        online != null &&
        online.isPaid &&
        _onlineMethods.contains(online.paymentMethod) &&
        (o.status == 'accepted' || o.status == 'preparing');
  }

  int get _alertMinutes =>
      _scope
          .session
          .bootstrap
          ?.branch
          .settings
          .alerts
          .unacceptedOnlineMinutes ??
      3;

  int _ageMinutes(DateTime? at) => at == null
      ? 0
      : _scope.services.now().difference(at).inMinutes.clamp(0, 100000);

  Future<void> _accept(PosOnlineOrder o) async {
    setState(() => _busy.add(o.uuid));
    final bool ok = await runGuarded(context, () => _online.accept(o.uuid));
    if (!mounted) return;
    setState(() => _busy.remove(o.uuid));
    if (ok) {
      // P6-32: a Telegram pickup gets its bag label (and its drinks their stickers) as it is accepted
      _labels.printLater(_labels.forOnline(o));
      showPosMessage(
        context,
        <String>[
          'Qabul qilindi: #${o.shortCode ?? ''}.',
          acceptedOutputText(
            _scope.session.bootstrap?.kitchenOutput ??
                const <PosStationOutput>[],
            thisDevice: _scope.session.bootstrap?.device?.uuid,
            pickup: _pickupOf(o.raw),
          ),
        ].join(' ').trim(),
      );
    }
    await refresh();
  }

  Future<void> _reject(PosOnlineOrder o) async {
    final PosRejectReason? reason = await showDialog<PosRejectReason>(
      context: context,
      builder: (BuildContext context) => SimpleDialog(
        title: Text('#${o.shortCode ?? ''} buyurtmani rad etish'),
        children: <Widget>[
          for (final PosRejectReason r in PosRejectReason.values)
            SimpleDialogOption(
              onPressed: () => Navigator.pop(context, r),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 10),
                child: Text(r.label, style: RzType.headline),
              ),
            ),
        ],
      ),
    );
    if (reason == null || !mounted) return;
    setState(() => _busy.add(o.uuid));
    // P3-26: orders.cancel bo'lmagan kassir menejer tasdig'i (PIN) bilan rad etadi
    final bool ok = await runGuarded(
      context,
      () => withApproval<PosOnlineOrder>(
        context,
        (String? token) =>
            _online.reject(o.uuid, reason: reason, approvalToken: token),
      ),
    );
    if (!mounted) return;
    setState(() => _busy.remove(o.uuid));
    if (ok) {
      showPosMessage(
        context,
        'Rad etildi: #${o.shortCode ?? ''}. Mijozga xabar boradi.',
      );
    }
    await refresh();
  }

  /// H2-P: "Ko'rdim". Never a dialog and never an error: the phones and the panel can answer too.
  Future<void> _markSeen(PosOpenOrder o) async {
    if (_busy.contains(o.uuid)) return;
    setState(() {
      _busy.add(o.uuid);
      _alarmLater.remove(o.uuid);
    });
    final PosOrderSeen seen = await _online.seen(o.uuid);
    if (!mounted) return;
    setState(() {
      _busy.remove(o.uuid);
      (seen == PosOrderSeen.later ? _alarmLater : _alarmDone).add(o.uuid);
    });
  }

  /// H2-P: the paid online orders whose alarm waits for a "Ko'rdim" this cashier may say. Offline: none, nothing is kept
  /// to be sent later.
  Widget _unseenColumn() => StreamBuilder<PosConnectivityState>(
    stream: _scope.data.connectivity.changes,
    builder: (BuildContext context, _) {
      final PosConnectivityState net = _scope.data.connectivity.state;
      final List<PosOpenOrder> unseen = <PosOpenOrder>[
        if (net.online &&
            !net.lan &&
            _scope.session.can(PosPermissions.ordersManage))
          for (final PosOpenOrder o in _open ?? const <PosOpenOrder>[])
            if (o.awaitsSeen && !_alarmDone.contains(o.uuid)) o,
      ];
      if (unseen.isEmpty) return const SizedBox.shrink();
      return Padding(
        padding: const EdgeInsets.only(top: 16),
        child: UnseenPaidOrders(
          key: const ValueKey<String>('queue-unseen'),
          orders: unseen,
          texts: SeenTexts.uz,
          busy: _busy,
          later: _alarmLater,
          ageMinutes: _ageMinutes,
          onSeen: _markSeen,
        ),
      );
    },
  );

  /// "Pulni qaytarish" of a sale whose receipt never came: the ordinary refund, over the bill as it is now. Given back
  /// whole, the order's page opens: it is cancelled there, as after any refund.
  Future<void> _giveBack(PosOpenOrder o, PosBill bill) async {
    if (_scope.data.offline?.active ?? false) {
      showPosMessage(
        context,
        "Pulni qaytarish uchun internet kerak. Aloqa tiklangach bosing.",
      );
      return;
    }
    setState(() => _busy.add(o.uuid));
    PosRefund? done;
    await runGuarded(context, () async {
      final PosOrder order = await _scope.data.orders.get(o.uuid);
      if (!mounted) return;
      final PosBilling billing = await _scope.data.billing.bills(o.uuid);
      if (!mounted) return;
      final PosBill? now = billing.bills
          .where((PosBill b) => b.uuid == bill.uuid)
          .firstOrNull;
      if (now == null || !canRefundBill(now, billing.refunds)) {
        showPosMessage(context, "Bu sotuvning puli allaqachon qaytarilgan.");
        return;
      }
      // (the dialog has its own waiting)
      setState(() => _busy.remove(o.uuid));
      done = await showRefundDialog(
        context,
        bill: now,
        order: order,
        refunds: billing.refunds,
      );
      if (!mounted || done == null) return;
      final PosBilling after = await _scope.data.billing.bills(o.uuid);
      if (!mounted || !after.givenBackInFull) return;
      await CashierRoutes.openBilling<void>(context, orderUuid: o.uuid);
    });
    if (!mounted) return;
    _fiscalRead.remove(o.uuid);
    setState(() => _busy.remove(o.uuid));
    await refresh();
  }

  /// Kutilayotgan sotuv cheklarini qayta so'raydi; chiqqanini chop etadi.
  Future<void> _retryFiscal(PosOpenOrder o) async {
    setState(() => _busy.add(o.uuid));
    await runGuarded(context, () async {
      final PosBilling billing = await _scope.data.billing.bills(o.uuid);
      var issued = 0;
      PosFiscalState? refused;
      for (final PosBill b in billing.bills) {
        if (!b.awaitingReceipt || !b.fiscal.isPending) {
          continue;
        }
        final PosBillResult r = await _scope.data.billing.fiscalRetry(b.uuid);
        if (r.bill.fiscal.status == 'issued') {
          issued++;
          if (mounted) await printSale(context, r.bill, null, listed: o);
        } else if (r.bill.fiscal.isRefused) {
          refused ??= r.bill.fiscal;
        }
      }
      if (!mounted) return;
      showPosMessage(
        context,
        issued > 0
            ? 'Chek chiqdi va chop etildi.'
            : refused != null
            ? refusedReceiptText(refused)
            : "Chek hali kutilmoqda: soliq tizimi javob bermadi.",
      );
    });
    if (!mounted) return;
    _fiscalRead.remove(o.uuid);
    setState(() => _busy.remove(o.uuid));
    await refresh();
  }

  Future<void> _openOrder(PosOpenOrder o) async {
    // Review L: a cash pickup is paid here; one already paid opens for its receipt and refund
    if (o.tillPayable) return _takeMoney(o);
    if (o.paidAtTill) {
      await CashierRoutes.openBilling<void>(context, orderUuid: o.uuid);
      if (mounted) await refresh();
      return;
    }
    if (!o.isPos) {
      showPosMessage(
        context,
        "Onlayn buyurtma #${o.shortCode ?? ''}: oshxonada. Holatini oshxona ekrani va hamkor panelida ko'rasiz.",
      );
      return;
    }
    await CashierRoutes.openOrder<void>(context, orderUuid: o.uuid);
    if (mounted) await refresh();
  }

  Future<void> _takeMoney(PosOpenOrder o) async {
    await takeOnlineMoney(context, o.uuid);
    if (mounted) await refresh();
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final List<PosOpenOrder>? open = _open;
    Widget body;
    if (open == null) {
      body = _error == null
          ? const LoadingBox()
          : Padding(
              padding: const EdgeInsets.all(24),
              child: InlineError(
                message: _error!.isNetworkError
                    ? "Aloqa yo'q: navbatni yuklab bo'lmadi."
                    : _error!.message,
                onRetry: () => unawaited(refresh()),
              ),
            );
    } else if (open.isEmpty && _pending.isEmpty && _finished.orders.isEmpty) {
      body = const EmptyState(
        icon: Icons.receipt_long_outlined,
        title: "Navbat bo'sh",
        message: "Barcha ochiq buyurtmalar (zal, olib ketish, onlayn) shu yerda bo'ladi.",
      );
    } else {
      body = LayoutBuilder(
        builder: (BuildContext context, BoxConstraints box) {
          // The paid ones under the new ones: "Qabul qilish" never moves under the finger
          final Widget online = Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[_onlineColumn(c), _unseenColumn()],
          );
          final Widget rest = _openColumn(c, open);
          if (box.maxWidth < 900) {
            return ListView(
              padding: const EdgeInsets.all(16),
              children: <Widget>[online, const SizedBox(height: 16), rest],
            );
          }
          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              SizedBox(
                width: (box.maxWidth * 0.4).clamp(380, 480),
                child: ListView(
                  padding: const EdgeInsets.all(16),
                  children: <Widget>[online],
                ),
              ),
              Expanded(
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(0, 16, 16, 16),
                  children: <Widget>[rest],
                ),
              ),
            ],
          );
        },
      );
    }
    return Material(color: c.page, child: body);
  }

  Widget _onlineColumn(RzColors c) => PosCard(
    title: 'Yangi onlayn buyurtmalar (${_pending.length})',
    trailing: IconButton(
      tooltip: 'Yangilash',
      icon: const Icon(Icons.refresh_rounded),
      onPressed: () => unawaited(refresh()),
    ),
    child: !_onlineAllowed
        ? Text(
            "Onlayn buyurtmalarni ko'rish uchun ruxsat yo'q.",
            style: RzType.body.copyWith(color: c.fgMuted),
          )
        : _pending.isEmpty
        ? Text(
            "Qabul kutayotgan buyurtma yo'q. Yangisi kelsa ovoz chiqadi.",
            style: RzType.body.copyWith(color: c.fgMuted),
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              for (final PosOnlineOrder o in _pending) ...<Widget>[
                _onlineCard(c, o),
                const SizedBox(height: 12),
              ],
            ],
          ),
  );

  Widget _onlineCard(RzColors c, PosOnlineOrder o) {
    final int age = _ageMinutes(o.createdAt);
    final bool late = age >= _alertMinutes;
    final bool busy = _busy.contains(o.uuid);
    // Rad etish: orders.cancel, bo'lmasa menejer tasdig'i bilan (P3-26)
    final bool approvalNeeded = !_scope.session.can(
      PosPermissions.ordersCancel,
    );
    return DecoratedBox(
      decoration: BoxDecoration(
        color: late ? Color.alphaBlend(c.warningSoft, c.surface) : c.surface,
        borderRadius: BorderRadius.circular(RzRadius.control),
        border: Border.all(
          color: late ? c.warning : c.line,
          width: late ? 2 : 1,
        ),
      ),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              children: <Widget>[
                Icon(channelIcon(o.channel), color: c.info),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    '#${o.shortCode ?? ''} · ${channelLabel(o.channel)}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: RzType.headline.copyWith(color: c.fg),
                  ),
                ),
                Text(
                  o.totalPrice.format(),
                  style: RzType.headline.copyWith(color: c.fg),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              <String>[
                switch (o.type) {
                  'delivery' => 'Yetkazish',
                  'pickup' => 'Olib ketish',
                  'dine_in' => 'Zalda',
                  _ => o.type,
                },
                // P6-34: a Telegram pickup for later says its time
                if (_pickupOf(o.raw) case final PosPickupTime p)
                  'vaqti: ${pickupTimeLabel(p)}',
                ?o.customerName,
                ?o.customerPhone,
                if (o.isPaid)
                  "To'langan"
                else
                  "To'lov: ${o.paymentMethod == 'cash' ? 'naqd' : (o.paymentMethod ?? '')}",
              ].join(' · '),
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
            if (o.deliveryAddress != null)
              Text(
                o.deliveryAddress!,
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            const SizedBox(height: 8),
            for (final PosOnlineOrderItem i in o.items.take(6))
              Text(
                '${i.quantityLabel ?? ''} × ${i.displayName}',
                style: RzType.body.copyWith(color: c.fg),
              ),
            if (o.notes != null && o.notes!.isNotEmpty)
              Text(
                'Izoh: ${o.notes}',
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
            const SizedBox(height: 8),
            Row(
              children: <Widget>[
                Icon(
                  late ? Icons.warning_amber_rounded : Icons.schedule_rounded,
                  size: 18,
                  color: late ? c.warningSoftFg : c.fgMuted,
                ),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    late
                        ? '${minutesLabel(age)} qabul qilinmadi — $_alertMinutes daqiqadan oshdi'
                        : (age == 0
                              ? 'Hozir keldi'
                              : '${minutesLabel(age)} oldin'),
                    style: RzType.footnote.copyWith(
                      color: late ? c.warningSoftFg : c.fgMuted,
                      fontWeight: late ? FontWeight.w700 : FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            LayoutBuilder(
              builder: (BuildContext context, BoxConstraints box) {
                final Widget accept = RzButton(
                  key: ValueKey<String>('accept-${o.uuid}'),
                  label: 'Qabul qilish',
                  icon: Icons.check_rounded,
                  variant: RzButtonVariant.success,
                  size: RzButtonSize.lg,
                  fullWidth: true,
                  loading: busy,
                  onPressed: busy ? null : () => _accept(o),
                );
                Widget reject({required bool fullWidth}) => Tooltip(
                  message: approvalNeeded
                      ? "Rad etish — menejer tasdig'i bilan"
                      : 'Rad etish',
                  child: RzButton(
                    key: ValueKey<String>('reject-${o.uuid}'),
                    label: 'Rad etish',
                    icon: approvalNeeded ? Icons.lock_outline_rounded : null,
                    variant: RzButtonVariant.danger,
                    size: RzButtonSize.lg,
                    fullWidth: fullWidth,
                    onPressed: busy ? null : () => _reject(o),
                  ),
                );
                // Side by side "Qabul qilish" would be cut on a narrow card
                if (box.maxWidth < 380) {
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      accept,
                      const SizedBox(height: 8),
                      reject(fullWidth: true),
                    ],
                  );
                }
                return Row(
                  children: <Widget>[
                    Expanded(child: accept),
                    const SizedBox(width: 8),
                    reject(fullWidth: false),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  /// Under a row of "Fiskal chek kutilmoqda": why the receipt was refused, the mark by hand and the money given back. Nothing
  /// while the server tells none of it.
  List<Widget> _waysOut(RzColors c, PosOpenOrder o) {
    final List<PosBill> bills = _waitingBills(o);
    return <Widget>[
      for (final PosBill b in bills) ...<Widget>[
        if (b.fiscal.isRefused)
          Padding(
            key: ValueKey<String>('fiscal-refused-${b.uuid}'),
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(
              refusedReceiptText(b.fiscal),
              style: RzType.body.copyWith(color: c.warningSoftFg),
            ),
          ),
        if (_waysOutButtons(o, b, many: bills.length > 1)
            case final List<Widget> buttons when buttons.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Wrap(spacing: 8, runSpacing: 8, children: buttons),
          ),
      ],
    ];
  }

  List<Widget> _waysOutButtons(
    PosOpenOrder o,
    PosBill b, {
    required bool many,
  }) {
    final String which = many ? ' (${b.number}-schyot)' : '';
    final bool busy = _busy.contains(o.uuid);
    return <Widget>[
      if (canMarkByHand(b, waysOut: _scope.data.billing.fiscalWaysOut))
        RzButton(
          key: ValueKey<String>('fiscal-manual-${b.uuid}'),
          label: 'Chek boshqa kassada chiqarilgan$which',
          icon: Icons.edit_note_rounded,
          variant: RzButtonVariant.secondary,
          onPressed: busy ? null : () => _markByHand(o, b),
        ),
      if (canRefundBill(
        b,
        _fiscalRead[o.uuid]?.billing.refunds ?? const <PosRefund>[],
      ))
        RzButton(
          key: ValueKey<String>('fiscal-refund-${b.uuid}'),
          label: 'Pulni qaytarish$which',
          icon: Icons.undo_rounded,
          variant: RzButtonVariant.secondary,
          onPressed: busy ? null : () => _giveBack(o, b),
        ),
    ];
  }

  Widget _openColumn(RzColors c, List<PosOpenOrder> open) {
    final List<PosOpenOrder> fiscal = open
        .where((PosOpenOrder o) => o.fiscalPending)
        .toList();
    final List<PosOpenOrder> shown = open.where((PosOpenOrder o) {
      return switch (_filter) {
        _Filter.all => true,
        _Filter.hall => o.channel == 'pos_hall',
        _Filter.takeaway => o.channel == 'pos_takeaway',
        _Filter.online => !o.isPos,
      };
    }).toList();
    final PosMoney total = PosMoney.sum(
      open
          .where((PosOpenOrder o) => o.isPos)
          .map((PosOpenOrder o) => o.totalPrice),
    );
    // P6-34: the orders for later (counter and Telegram pickups) with their time, the soonest first
    final List<(PosOpenOrder, PosPickupTime)> later =
        <(PosOpenOrder, PosPickupTime)>[
          for (final PosOpenOrder o in open)
            if (_pickupOf(o.raw) case final PosPickupTime p when p.waiting)
              (o, p),
        ]..sort(
          ((PosOpenOrder, PosPickupTime) a, (PosOpenOrder, PosPickupTime) b) =>
              a.$2.pickupAt.compareTo(b.$2.pickupAt),
        );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (later.isNotEmpty) ...<Widget>[
          PosCard(
            key: const ValueKey<String>('queue-scheduled'),
            title: 'Vaqtga (${later.length})',
            trailing: Text(
              'Oshxonaga vaqtida chiqadi',
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                for (final (PosOpenOrder o, PosPickupTime p) in later)
                  ListTile(
                    key: ValueKey<String>('scheduled-${o.uuid}'),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 4),
                    leading: Icon(Icons.schedule_rounded, color: c.infoSoftFg),
                    title: Text(
                      '${pickupTimeLabel(p)} · ${closedPlace(o)}',
                      style: RzType.headline.copyWith(color: c.fg),
                    ),
                    subtitle: Text(
                      <String>[
                        if (o.shortCode != null) '#${o.shortCode}',
                        if (o.raw['queue'] case {'number': final Object n})
                          'raqam $n',
                        '${o.itemsCount} taom',
                        if (p.kitchenFireAt != null)
                          'oshxonaga ${hm(p.kitchenFireAt!)}',
                      ].join(' · '),
                      style: RzType.footnote.copyWith(color: c.fgMuted),
                    ),
                    trailing: Text(
                      o.totalPrice.format(),
                      style: RzType.headline.copyWith(color: c.fg),
                    ),
                    onTap: () => _openOrder(o),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 16),
        ],
        if (fiscal.isNotEmpty) ...<Widget>[
          PosCard(
            title: 'Fiskal chek kutilmoqda (${fiscal.length})',
            color: Color.alphaBlend(c.warningSoft, c.surface),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Text(
                  _scope.data.billing.fiscalWaysOut
                      ? 'Pul olingan, sotuv cheki chiqmagan: chek chiqmaguncha buyurtma yopilmaydi.'
                      : "Pul olingan, sotuv cheki chiqmagan: chek chiqmaguncha buyurtma yopilmaydi va smena yopilmaydi.",
                  style: RzType.footnote.copyWith(color: c.warningSoftFg),
                ),
                const SizedBox(height: 8),
                for (final PosOpenOrder o in fiscal) ...<Widget>[
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Icon(
                      Icons.hourglass_top_rounded,
                      color: c.warningSoftFg,
                    ),
                    title: Text(closedPlace(o)),
                    subtitle: Text(
                      <String>[
                        '#${o.shortCode ?? ''}',
                        // A counter sale is known by the number on the guest's talon
                        if (o.queueNumber case final int n) 'raqam $n',
                        o.totalPrice.format(),
                      ].join(' · '),
                    ),
                    trailing: RzButton(
                      key: ValueKey<String>('fiscal-retry-${o.uuid}'),
                      label: 'Qayta urinish',
                      variant: RzButtonVariant.secondary,
                      loading: _busy.contains(o.uuid),
                      onPressed: () => _retryFiscal(o),
                    ),
                  ),
                  ..._waysOut(c, o),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
        ],
        PosCard(
          title: 'Ochiq buyurtmalar (${open.length})',
          trailing: Text(
            'Jami ${total.format()}',
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              ChoiceRow<_Filter>(
                options: <_Filter, String>{
                  _Filter.all: 'Hammasi',
                  _Filter.hall:
                      'Zal (${open.where((PosOpenOrder o) => o.channel == 'pos_hall').length})',
                  _Filter.takeaway:
                      'Olib ketish (${open.where((PosOpenOrder o) => o.channel == 'pos_takeaway').length})',
                  _Filter.online:
                      'Onlayn (${open.where((PosOpenOrder o) => !o.isPos).length})',
                },
                selected: _filter,
                onSelected: (_Filter f) => setState(() => _filter = f),
              ),
              const SizedBox(height: 8),
              if (shown.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  child: Text(
                    "Bu turda ochiq buyurtma yo'q.",
                    style: RzType.body.copyWith(color: c.fgMuted),
                  ),
                ),
              for (final PosOpenOrder o in shown) _orderRow(c, o),
            ],
          ),
        ),
        if (_finished.orders.isNotEmpty || _finished.held) ...<Widget>[
          const SizedBox(height: 16),
          // The last thing in this scroll view: its rows are built as they are scrolled to
          ClosedOrdersCard(closed: _finished, onChanged: refresh),
        ],
      ],
    );
  }

  /// P6-34: ro'yxat qatoridagi olib ketish vaqti (`pickup`), yo'q — `null`.
  static PosPickupTime? _pickupOf(Map<String, Object?> raw) {
    final Object? p = raw['pickup'];
    if (p is! Map) return null;
    try {
      return PosPickupTime.fromJson(PosJson.of(p));
    } on FormatException {
      return null;
    }
  }

  /// What stands out of an open order; `null`: nothing.
  Widget? _orderPill(PosOpenOrder o) {
    if (_pickupOf(o.raw) case final PosPickupTime p when p.waiting) {
      return TonePill(
        label: pickupTimeLabel(p) ?? 'Vaqtga',
        tone: StatusTone.info,
        icon: Icons.schedule_rounded,
      );
    }
    if (o.fiscalPending) {
      return const TonePill(
        label: 'Fiskal chek kutilmoqda',
        tone: StatusTone.warning,
      );
    }
    if (o.billRequested && !o.billLocked) {
      return const TonePill(
        label: "Schyot so'raldi",
        tone: StatusTone.warning,
        icon: Icons.receipt_long_outlined,
      );
    }
    if (o.billLocked) {
      return const TonePill(
        label: 'Schyot chiqdi',
        tone: StatusTone.info,
        icon: Icons.print_outlined,
      );
    }
    if (o.paidAtTill) {
      return const TonePill(
        label: 'Puli olingan',
        tone: StatusTone.success,
        icon: Icons.check_circle_outline_rounded,
      );
    }
    return null;
  }

  Widget _orderRow(RzColors c, PosOpenOrder o) {
    final bool byNumber =
        o.queueNumber != null && o.table == null && o.tableRef == null;
    final int age = _ageMinutes(o.openedAt);
    final Widget? pill = _orderPill(o);
    final Widget? takeMoney = o.tillPayable
        ? RzButton(
            key: ValueKey<String>('take-money-${o.uuid}'),
            label: 'Pulni olish',
            icon: Icons.payments_rounded,
            onPressed: () => unawaited(_takeMoney(o)),
          )
        : null;
    // On a phone the pill and the button stand under the text: beside the sum they leave no room for it
    final bool narrow = MediaQuery.sizeOf(context).width < 480;
    final Widget facts = Text(
      <String>[
        if (byNumber)
          closedPlace(o)
        else if (o.queueNumber case final int n)
          orderNumberLabel(n),
        if (o.shortCode != null) '#${o.shortCode}',
        if ((o.guestsCount ?? 0) > 0) '${o.guestsCount} mehmon',
        if (o.waiter?.name != null) o.waiter!.name!,
        '${o.itemsCount} taom',
        formatOpenDuration(Duration(minutes: age)),
      ].join(' · '),
      style: RzType.footnote.copyWith(color: c.fgMuted),
    );
    return ListTile(
      key: ValueKey<String>('open-${o.uuid}'),
      contentPadding: const EdgeInsets.symmetric(horizontal: 4),
      minVerticalPadding: 10,
      onTap: () => _openOrder(o),
      leading: Icon(channelIcon(o.channel), color: c.fgMuted),
      title: Text(
        byNumber ? orderNumberTitle(o.queueNumber!) : closedPlace(o),
        style: RzType.headline.copyWith(color: c.fg),
      ),
      subtitle: narrow && (pill != null || takeMoney != null)
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                facts,
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: <Widget>[?pill, ?takeMoney],
                ),
              ],
            )
          : facts,
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          if (!narrow) ...<Widget>[
            ?pill,
            if (takeMoney != null) ...<Widget>[
              const SizedBox(width: 8),
              takeMoney,
            ],
            const SizedBox(width: 8),
          ],
          // (large text on a phone: the sum shrinks, the order's number is not broken in two)
          ConstrainedBox(
            constraints: BoxConstraints(
              maxWidth: narrow ? 112 : double.infinity,
            ),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                o.totalPrice.format(),
                style: RzType.headline.copyWith(color: c.fg),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
