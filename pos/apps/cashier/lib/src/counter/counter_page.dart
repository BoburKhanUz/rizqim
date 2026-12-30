import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/billing/cashier_ui.dart';
import '../features/billing/fiscal_words.dart';
import '../features/billing/payment_activity.dart';
import '../features/billing/payment_page.dart';
import '../features/order/frequent_items.dart';
import '../features/order/kitchen_tickets.dart';
import '../features/order/combo_sheet.dart';
import '../features/order/line_dialogs.dart';
import '../features/order/menu_panel.dart';
import '../features/order/order_controller.dart' show OrderNotice;
import '../features/order/order_draft.dart';
import '../features/order/order_dialogs.dart' show confirmDialog;
import '../features/order/order_format.dart';
import '../features/order/quick_modifiers.dart';
import '../features/order/takeaway_widgets.dart';
import '../features/queue/closed_orders.dart';
import '../features/shift/z_close_page.dart';
import '../menu_day/menu_day.dart';
import '../printing/label_preview.dart';
import '../printing/label_printing.dart';
import '../shell/approval_dialog.dart';
import '../shell/destinations.dart';
import '../shell/pos_scope.dart';
import '../shell/routes.dart';
import '../shell/update_notice.dart';
import 'counter_controller.dart';
import 'counter_format.dart';
import 'counter_queue.dart';
import 'counter_ready.dart';
import 'counter_talon.dart';

/// Telefon joylashuvi shu endan tor ekranda (portret Android telefon).
const double counterPhoneWidth = 600;

/// P6-12 "Tez kassa" (A1, A4, A5): menyu panjarasi (kategoriyalar, qidiruv, tez-tez, tez miqdor ×2…×10), bosish = +1,
/// majburiy qo'shimchasi bor taomda — tanlov oynasi; savat yonda (planshet) yoki pastda (telefon). "To'lash" — navbat
/// raqami va buyurtma (taomlar darhol oshxonaga), so'ng to'lov sahifasi; to'langach talon chop etiladi yoki ekranda
/// ko'rsatiladi va "Keyingi mijoz" bir bosishda yangi savat ochadi (keyingi taom bosilsa ham).
///
/// Tezlik: bitta taomli buyurtma — 3 bosish (taom, "To'lash", to'lov sahifasida "To'lash").
///
/// `queue_calling` moduli bilan: "Tayyor" ro'yxati ("Berildi", "Qayta chaqirish"), raqam tayyor bo'lganda ovoz va ekranda
/// e'lon. `phone_mode` moduli bilan: smena bir bosishda ochiladi va yopiladi, printer bo'lmasa talon va chek ekranda.
class CounterPage extends StatefulWidget {
  const CounterPage({super.key});

  @override
  State<CounterPage> createState() => _CounterPageState();
}

class _CounterPageState extends State<CounterPage> with RefreshingState {
  CounterController? _ctl;
  CounterReadyBoard? _board;

  /// P6-32: stakan stikerlari va paket yorlig'i (to'lovdan keyin).
  late CashierLabels _labels;
  StreamSubscription<OrderNotice>? _noticeSub;
  StreamSubscription<String>? _boardErrors;
  StreamSubscription<PosEvent>? _menuSub;
  bool _openingShift = false;

  /// P6-25: "Stol raqami" maydoni (savat bilan tozalanadi).
  final TextEditingController _plate = TextEditingController();

  /// F2: the dish search. The cart takes the arrow and Ctrl keys only while [_cartFocus] holds the focus.
  final FocusNode _searchFocus = FocusNode();
  final FocusNode _cartFocus = FocusNode(debugLabel: 'cart');
  int? _selectedLine;

  PosScope get _scope => PosScope.of(context);

  void _syncPlate() {
    final String text = _ctl?.tableLabel ?? '';
    if (_ctl?.stage == CounterStage.cart &&
        text.isEmpty &&
        _plate.text.isNotEmpty) {
      _plate.clear();
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_ctl != null) return;
    final PosScope scope = _scope;
    final CounterController ctl = CounterController(
      data: scope.data,
      tickets: KitchenTickets(
        printing: scope.printing,
        bootstrap: () => scope.session.bootstrap,
        now: scope.services.now,
      ),
      frequent: FrequentItems.of(scope.data),
      queue: CounterQueueNumbers.of(scope.data, clock: scope.services.now),
      now: scope.services.now,
    );
    _ctl = ctl;
    _labels = CashierLabels(
      printing: scope.printing,
      bootstrap: () => scope.session.bootstrap,
      catalog: () => ctl.catalog,
      now: scope.services.now,
    );
    _noticeSub = ctl.notices.listen(_notice);
    // P6-14: the customer display shows this cart (only with the `customer_display` module)
    scope.data.displayFeed.enabled = scope.session.hasModule(
      PosModule.customerDisplay,
    );
    ctl.addListener(_publishDisplay);
    ctl.addListener(_syncPlate);
    ctl.addListener(_syncPaying);
    ctl.addListener(_syncChange);
    unawaited(ctl.load());
    unawaited(ctl.queue.topUp());
    startRefreshing(
      scope.realtime,
      filter: (PosEvent e) =>
          e is PosFiscalReceiptUpdated || e is PosOrderBillChanged,
    );
    if (scope.session.queueCalling) {
      final CounterReadyBoard board = CounterReadyBoard(
        repository: ctl.queue.repository,
        now: scope.services.now,
        realtime: scope.realtime,
        branchId: scope.session.branchId,
        pollInterval: scope.services.pollInterval,
        livePollInterval: scope.services.livePollInterval,
        // P6 B: the display tablets on the LAN hear "ready", "called", "handed" from the till too
        onQueue: scope.services.lanPublisher.queue,
      )..start();
      _board = board;
      _boardErrors = board.errors.listen(
        (String m) => _notice(OrderNotice(m, error: true)),
      );
    }
    _menuSub = scope.realtime?.events.listen((PosEvent e) {
      if (e is PosMenuAvailabilityChanged) {
        unawaited(ctl.refreshAvailability());
      }
    });
  }

  /// Only a paid sale on the screen that waits for its fiscal receipt has something to read again.
  @override
  Future<void> refresh() async => _ctl?.refreshReceipt();

  /// M5 S5 (review M1): a sale waiting for its payment ("To'lov kutilmoqda") is a payment in progress.
  PaymentHold? _awaiting;

  void _syncPaying() {
    if (_ctl?.stage == CounterStage.awaitingPayment) {
      _awaiting ??= _scope.services.payments.begin();
    } else {
      _awaiting?.release();
      _awaiting = null;
    }
  }

  CounterStage _lastStage = CounterStage.cart;

  /// The next guest's cart begins here, with no other page opened: the change of the one before leaves the screen.
  void _syncChange() {
    final CounterStage stage = _ctl!.stage;
    if (stage == CounterStage.cart && _lastStage != stage) hideChangeMessage();
    _lastStage = stage;
  }

  CounterStage? _shownStage;
  int _shownRevision = -1;

  /// Mijoz ekraniga joriy chek: savat, to'lov (summa, raqam), to'landi ("Rahmat"), keyingi mijoz — bo'sh ekran.
  void _publishDisplay() {
    final CounterController ctl = _ctl!;
    final DisplayFeed feed = _scope.data.displayFeed;
    if (!feed.enabled) return;
    final CounterStage stage = ctl.stage;
    final int revision = Object.hash(
      stage,
      ctl.estimate.tiyin,
      ctl.count,
      ctl.total.tiyin,
      ctl.number,
    );
    if (stage == _shownStage && revision == _shownRevision) return;
    _shownStage = stage;
    _shownRevision = revision;
    if (stage == CounterStage.cart && ctl.isEmpty) {
      feed.idle();
      return;
    }
    final List<PosDisplayLine> lines = <PosDisplayLine>[
      for (final DraftLine l in ctl.lines)
        PosDisplayLine(
          name: l.name,
          quantity: l.quantity,
          unit: l.variant.unit.isMeasured ? l.variant.unit.label : null,
          price: l.variant.price + l.modifiersPrice,
          total: l.estimate,
          modifiers: l.modifierLabels,
        ),
    ];
    final PosMoney total = stage == CounterStage.done
        ? ctl.receipt!.total
        : ctl.total;
    feed.publish(
      PosDisplayCart(
        state: switch (stage) {
          CounterStage.cart => PosDisplayScreen.cart,
          CounterStage.awaitingPayment => PosDisplayScreen.payment,
          CounterStage.done => PosDisplayScreen.paid,
        },
        lines: lines,
        subtotal: total,
        total: total,
        queueNumber: stage == CounterStage.done
            ? ctl.receipt!.number
            : ctl.number,
      ),
    );
  }

  @override
  void dispose() {
    _ctl?.removeListener(_publishDisplay);
    _ctl?.removeListener(_syncPlate);
    _ctl?.removeListener(_syncPaying);
    _ctl?.removeListener(_syncChange);
    _awaiting?.release();
    _plate.dispose();
    _searchFocus.dispose();
    _cartFocus.dispose();
    unawaited(_noticeSub?.cancel());
    unawaited(_boardErrors?.cancel());
    unawaited(_menuSub?.cancel());
    _board?.dispose();
    _ctl?.dispose();
    super.dispose();
  }

  void _notice(OrderNotice n) {
    if (!mounted) return;
    final RzColors c = context.rz;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(n.message),
          backgroundColor: n.error ? c.danger : null,
          duration: Duration(seconds: n.error ? 5 : 2),
        ),
      );
  }

  Future<T> _approve<T>(Future<T> Function(String? token) action) =>
      withApproval<T>(context, action);

  // --- menyu ---------------------------------------------------------------------------------------------------------

  Future<void> _onProductTap(PosProduct p) async {
    final CounterController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    if (ctl.stage == CounterStage.awaitingPayment) {
      _notice(
        const OrderNotice(
          "Avval to'lovni yakunlang yoki buyurtmani bekor qiling.",
          error: true,
        ),
      );
      return;
    }
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    // P6-31: a combo opens its slot sheet (the default combo: one more tap, «Qo'shish»)
    if (p.isCombo) {
      final int times = ctl.multiplier;
      final ComboSheetResult? r = await showComboSheet(
        context,
        product: p,
        variant: v,
        catalog: cat,
        quantity: times,
      );
      if (r == null || !mounted) return;
      ctl
        ..setMultiplier(1)
        ..add(p, v, quantity: PosQuantity.whole(r.quantity), combo: r.choice);
      return;
    }
    PosQuantity? qty;
    if (v.unit.isMeasured) {
      qty = await showQuantityKeypad(
        context,
        title: p.name,
        variant: v,
        batch: cat.batchFor(v),
      );
      if (qty == null || !mounted) return;
    }
    // P6-32: the defaults preselected (a quick group's default needs no dialog)
    Map<String, int> mods = defaultModifiers(p, availability: cat.availability);
    if (needsModifierChoice(p, availability: cat.availability)) {
      final Map<String, int>? chosen = await showPosModifierDialog(
        context,
        title: p.name,
        groups: modifierSpecs(p, availability: cat.availability),
        initial: mods,
        basePrice: v.price,
      );
      if (chosen == null || !mounted) return;
      mods = chosen;
    }
    ctl.add(p, v, quantity: qty, modifiers: mods);
  }

  /// P6-32: hajm tugmasi (menyu tugmasida): taom shu hajm va qolgan standart tanlov bilan, bir bosishda.
  Future<void> _onQuickSize(PosProduct p, PosModifier size) async {
    final CounterController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    if (ctl.stage == CounterStage.awaitingPayment) return;
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    final PosModifierGroup group = sizeGroupOf(p)!;
    final Map<String, int> mods = toggleQuickModifier(
      <String, int>{
        for (final MapEntry<String, int> e in defaultModifiers(
          p,
          availability: cat.availability,
        ).entries)
          if (!group.modifiers.any((PosModifier m) => m.uuid == e.key))
            e.key: e.value,
      },
      group,
      size,
    );
    if (needsDialogWith(p, mods)) {
      final Map<String, int>? chosen = await showPosModifierDialog(
        context,
        title: p.name,
        groups: modifierSpecs(p, availability: cat.availability),
        initial: mods,
        basePrice: v.price,
      );
      if (chosen == null || !mounted) return;
      ctl.add(p, v, modifiers: chosen);
      return;
    }
    ctl.add(p, v, modifiers: mods);
  }

  /// P6-31: savatdagi kombo qatori — tanlovni o'zgartirish.
  Future<void> _editCombo(DraftLine l) async {
    final CounterController ctl = _ctl!;
    final PosCatalog? cat = ctl.catalog;
    if (cat == null || !ctl.editable || l.combo == null) return;
    final ComboSheetResult? r = await showComboSheet(
      context,
      product: l.product,
      variant: l.variant,
      catalog: cat,
      initial: l.combo,
      quantity: l.quantity.wholePart,
    );
    if (r == null || !mounted) return;
    ctl.updateCombo(l.key, r.choice, PosQuantity.whole(r.quantity));
  }

  /// Uzoq bosish: ixtiyoriy qo'shimchalar bilan (piyoz, achchiq ...).
  Future<void> _onProductLongPress(PosProduct p) async {
    final CounterController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    if (ctl.stage == CounterStage.awaitingPayment) return;
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    if (p.isCombo) return _onProductTap(p);
    if (p.modifierGroups.isEmpty) {
      ctl.add(p, v);
      return;
    }
    final Map<String, int>? chosen = await showPosModifierDialog(
      context,
      title: p.name,
      groups: modifierSpecs(p, availability: cat.availability),
      initial: defaultModifiers(p, availability: cat.availability),
      basePrice: v.price,
    );
    if (chosen == null || !mounted) return;
    ctl.add(p, v, modifiers: chosen);
  }

  // --- to'lov ---------------------------------------------------------------------------------------------------------

  /// M5 S5 (review M1): the whole pay flow (bill, payment, talon) is a payment in progress.
  Future<void> _pay() async {
    final PaymentHold hold = _scope.services.payments.begin();
    try {
      await _payFlow();
    } finally {
      hold.release();
    }
  }

  Future<void> _payFlow() async {
    final CounterController ctl = _ctl!;
    final PosBill? bill = await ctl.checkout(approve: _approve);
    if (bill == null || !mounted) return;
    final Set<String> told = <String>{
      for (final PosPayment p in bill.payments) p.uuid,
    };
    // The till locked itself on the page that waits for the receipt: the sale is finished all the same (the talon)
    PaymentOutcome? signedOut;
    final PaymentOutcome? closed = await CashierRoutes.push<PaymentOutcome>(
      context,
      PaymentPage(
        bill: bill,
        order: ctl.order,
        told: told,
        onSignedOut: (PaymentOutcome o) => signedOut = o,
      ),
    );
    final PaymentOutcome? outcome = closed ?? signedOut;
    if (!mounted) return;
    var change = PosMoney.zero;
    if (outcome == null) {
      // No drawer here, as on the bill's page: it opens only with the payment's own answer
      final LostRequestMemory memory = _scope.services.lostRequests;
      final String scope = LostRequest.billPayScope(bill.uuid);
      change = await ctl.refreshSale(
        told: told,
        sent: memory.cashUntold(scope),
      );
      if (change.isPositive) memory.cashTold(scope);
    } else {
      change = outcome.change;
      await ctl.paymentFinished(
        outcome.bill,
        order: outcome.order,
        change: change,
        leaving: signedOut != null,
      );
    }
    if (!mounted) return;
    final CounterReceipt? r = ctl.receipt;
    if (r == null) {
      // A part is paid (one bill of several, a part payment): its change is told here, the rest is paid on this screen
      // (not over the PIN screen: a locked till shows no guest's change)
      if (_scope.services.auth.staff != null &&
          (outcome != null || change.isPositive)) {
        showChangeMessage(
          context,
          change,
          "Qisman to'landi. Qoldi: ${ctl.total.format()}",
        );
      }
      return;
    }
    // P6-32 (pay first): the cup stickers and the bag label go to the label printer; never waited for, never blocking
    _labels.printLater(_labels.forOrder(r.order, number: r.number));
    // A4: the talon goes with the sale receipt; no printer (phone mode) — the number is on the screen
    await printTalon(context, r, quiet: true);
  }

  /// P6-34: "Vaqtga": filialning vaqtlari, bir bosishda (savatda — ochishda yuboriladi; ochilganda — serverda).
  Future<void> _pickTime() async {
    final CounterController ctl = _ctl!;
    final PickupPick? pick = await showPickupSlots(
      context,
      load: ctl.pickupSlots,
      current: ctl.pickupLabel,
    );
    if (pick == null || !mounted) return;
    await ctl.setPickupAt(pick.slot?.at, label: pick.slot?.time);
  }

  Future<void> _removePackaging(PosPackagingLine l) async {
    final CounterController ctl = _ctl!;
    if (ctl.packagingLocked) return;
    final String? reason = await askPackagingReason(context, l);
    if (reason == null || !mounted) return;
    await ctl.removePackaging(l.ruleId, reason, approve: _approve);
  }

  Future<void> _cancelSale() async {
    final CounterController ctl = _ctl!;
    final String? reason = await askReason(
      context,
      title: 'Buyurtmani bekor qilish',
      message: "Taomlar oshxonaga yuborilgan: sexga «O'CHIRILDI» markasi chiqadi. Menejer tasdig'i kerak bo'lishi mumkin.",
      presets: const <String>[
        'Mijoz voz kechdi',
        'Xato kiritildi',
        'Pul yetmadi',
      ],
      confirmLabel: 'Bekor qilish',
      confirmVariant: RzButtonVariant.danger,
    );
    if (reason == null || !mounted) return;
    await ctl.cancelSale(reason, approve: _approve);
  }

  // --- smena (telefon rejimi: bir bosishda) ------------------------------------------------------------------------------

  Future<void> _openShift() async {
    final PosScope scope = _scope;
    if (!scope.session.phoneMode) {
      scope.go(CashierDestination.shift);
      return;
    }
    setState(() => _openingShift = true);
    final bool ok = await runGuarded(context, () async {
      final PosShift shift = await withApproval<PosShift>(
        context,
        (String? token) => scope.data.shifts.open(openingCash: PosMoney.zero),
      );
      scope.session.updateShift(shift.toSummary());
    });
    if (!mounted) return;
    // The banner goes away: no snackbar over the phone's cart bar
    setState(() => _openingShift = false);
    if (!ok) return;
  }

  Future<void> _closeShift() async {
    final PosScope scope = _scope;
    final String? uuid = scope.session.shift?.uuid;
    if (uuid == null) return;
    await runGuarded(context, () async {
      final PosShiftWithReport x = await scope.data.shifts.xReport(uuid);
      final PosShift? shift = x.shift;
      if (!mounted || shift == null || x.report == null) return;
      final PosShift? closed = await CashierRoutes.push<PosShift>(
        context,
        ZClosePage(shift: shift, report: x.report!),
      );
      if (closed != null && mounted) {
        showPosMessage(context, 'Smena yopildi.');
        // M5 S5: the full `update_required` notice after a shift close ("Davom etish" closes it)
        unawaited(showUpdateRequiredNotice(context, scope.services));
      }
    });
  }

  // --- klaviatura -----------------------------------------------------------------------------------------------------

  Map<Type, Action<Intent>> _pageActions(CounterController ctl) =>
      <Type, Action<Intent>>{
        PosSearchIntent: PosShortcutAction<PosSearchIntent>(
          (_) => _searchFocus.requestFocus(),
          enabled: () => _searchFocus.context != null,
        ),
        PosNewSaleIntent: PosShortcutAction<PosNewSaleIntent>(
          (_) => ctl.nextCustomer(),
          enabled: () => ctl.stage == CounterStage.done,
        ),
        PosOpenPaymentIntent: PosShortcutAction<PosOpenPaymentIntent>(
          (_) => unawaited(_pay()),
          enabled: () => _canPay(ctl),
        ),
        PosClearCartIntent: PosShortcutAction<PosClearCartIntent>(
          (_) => unawaited(_confirmClear()),
          enabled: () => _canClear(ctl),
        ),
      };

  bool _canClear(CounterController ctl) =>
      ctl.stage == CounterStage.cart &&
      !ctl.isEmpty &&
      (ctl.editable || ctl.openUnknown);

  Future<void> _confirmClear() async {
    final bool ok = await confirmDialog(
      context,
      title: 'Savat tozalansinmi?',
      message: "Savatdagi hamma taom o'chiriladi.",
      confirmLabel: 'Tozalash',
      danger: true,
    );
    if (ok && mounted && _canClear(_ctl!)) _ctl!.clear();
  }

  DraftLine? _selected(CounterController ctl) =>
      ctl.lines.where((DraftLine l) => l.key == _selectedLine).firstOrNull;

  void _selectLine(CounterController ctl, int delta) {
    final List<DraftLine> lines = ctl.lines;
    final int at = lines.indexWhere((DraftLine l) => l.key == _selectedLine);
    final int next = at < 0 ? 0 : (at + delta).clamp(0, lines.length - 1);
    setState(() => _selectedLine = lines[next].key);
  }

  /// The picked line is outlined for keyboard and mouse users only: a touch screen looks as before.
  bool get _showSelected =>
      _cartFocus.hasFocus &&
      FocusManager.instance.highlightMode == FocusHighlightMode.traditional;

  /// The lines of the cart: a tap (or Tab) focuses them, then arrows pick a line and Ctrl keys change it.
  Widget _cartKeys(CounterController ctl, Widget list) => Actions(
    actions: <Type, Action<Intent>>{
      PosCartSelectIntent: PosShortcutAction<PosCartSelectIntent>(
        (PosCartSelectIntent i) => _selectLine(ctl, i.delta),
        enabled: () => _cartFocus.hasFocus && !ctl.isEmpty,
      ),
      PosCartStepIntent: PosShortcutAction<PosCartStepIntent>(
        (PosCartStepIntent i) => ctl.step(_selectedLine!, i.delta),
        enabled: () {
          final DraftLine? l = _selected(ctl);
          return ctl.editable && l != null && !l.variant.unit.isMeasured;
        },
      ),
      PosCartRemoveIntent: PosShortcutAction<PosCartRemoveIntent>((_) {
        ctl.remove(_selectedLine!);
      }, enabled: () => ctl.editable && _selected(ctl) != null),
    },
    child: Focus(
      key: const ValueKey<String>('cart-focus'),
      focusNode: _cartFocus,
      onFocusChange: (bool focused) {
        if (!mounted) return;
        setState(() {
          if (focused && _selected(ctl) == null && !ctl.isEmpty) {
            _selectedLine = ctl.lines.first.key;
          }
        });
      },
      child: Listener(
        onPointerDown: (_) => _cartFocus.requestFocus(),
        child: list,
      ),
    ),
  );

  // --- ko'rinish ------------------------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final CounterController ctl = _ctl!;
    return PosShortcutPage(actions: _pageActions(ctl), child: _page(ctl));
  }

  Widget _page(CounterController ctl) {
    final RzColors c = context.rz;
    return Material(
      color: c.page,
      child: ListenableBuilder(
        listenable: Listenable.merge(<Listenable>[ctl, ?_board]),
        builder: (BuildContext context, _) {
          final PosException? error = ctl.loadError;
          if (error != null && ctl.catalog == null) {
            return InlineError(
              message: error.isNetworkError
                  ? "Aloqa yo'q: menyuni yuklab bo'lmadi."
                  : error.message,
              onRetry: () => unawaited(ctl.load()),
            );
          }
          if (ctl.catalog == null) {
            return const Center(child: CircularProgressIndicator());
          }
          return LayoutBuilder(
            builder: (BuildContext context, BoxConstraints box) {
              final bool phone = box.maxWidth < counterPhoneWidth;
              return phone ? _phone(ctl) : _tablet(ctl, box.maxWidth);
            },
          );
        },
      ),
    );
  }

  Widget _tablet(CounterController ctl, double width) {
    final RzColors c = context.rz;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Expanded(child: _menuColumn(ctl, phone: false, tight: width < 1100)),
        VerticalDivider(width: 1, color: c.line),
        SizedBox(
          width: width >= 1200 ? 420 : 360,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (_board != null && _hasQueue)
                ConstrainedBox(
                  constraints: const BoxConstraints(maxHeight: 240),
                  child: _ReadyList(board: _board!, kds: _kds),
                ),
              Expanded(child: _cart(ctl, phone: false)),
            ],
          ),
        ),
      ],
    );
  }

  bool get _hasQueue =>
      _board != null &&
      !_board!.disabled &&
      (_board!.ready.isNotEmpty || (!_kds && _board!.preparing.isNotEmpty));

  bool get _kds => _scope.session.hasModule(PosModule.kds);

  Widget _phone(CounterController ctl) {
    if (ctl.stage == CounterStage.done) {
      return SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: _doneView(ctl, phone: true),
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Expanded(child: _menuColumn(ctl, phone: true)),
        PosCartBar(
          count: ctl.count,
          total: ctl.total,
          number:
              ctl.stage == CounterStage.awaitingPayment && ctl.number != null
              ? '${ctl.number}'
              : null,
          busy: ctl.busy,
          onOpen: () => unawaited(_openCartSheet()),
          onPay: _canPay(ctl) ? () => unawaited(_pay()) : null,
        ),
      ],
    );
  }

  bool _canPay(CounterController ctl) =>
      !ctl.busy &&
      (ctl.stage == CounterStage.awaitingPayment ||
          (ctl.stage == CounterStage.cart && !ctl.isEmpty));

  Future<void> _openCartSheet() {
    final PosScope scope = _scope;
    final CounterController ctl = _ctl!;
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (BuildContext sheet) => PosScope(
        services: scope.services,
        realtime: scope.realtime,
        navigate: scope.navigate,
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(sheet).height * 0.8,
          ),
          child: ListenableBuilder(
            listenable: ctl,
            builder: (BuildContext context, _) => _cart(
              ctl,
              phone: true,
              onPay: () {
                Navigator.of(sheet).pop();
                unawaited(_pay());
              },
              onCancel: () {
                Navigator.of(sheet).pop();
                unawaited(_cancelSale());
              },
            ),
          ),
        ),
      ),
    );
  }

  Widget _menuColumn(
    CounterController ctl, {
    required bool phone,
    bool tight = false,
  }) {
    final PosScope scope = _scope;
    final PosSession session = scope.session;
    final PosCatalog cat = ctl.catalog!;
    final ReadyAnnouncement? said = _board?.announcement;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (session.shift == null) _shiftBanner(session, phone: phone),
        if (said != null) _announcementBanner(said),
        Padding(
          padding: EdgeInsets.fromLTRB(12, phone ? 8 : 12, 12, 0),
          child: _header(ctl, phone: phone, tight: tight),
        ),
        Expanded(
          child: MenuPanel(
            searchFocus: _searchFocus,
            catalog: cat,
            enabled: ctl.stage != CounterStage.awaitingPayment && !ctl.busy,
            columns: phone ? 1 : null,
            frequent: FrequentItems.of(scope.data).top(cat),
            onTap: (PosProduct p) => unawaited(_onProductTap(p)),
            onLongPress: (PosProduct p) => unawaited(_onProductLongPress(p)),
            onQuickPick: (PosProduct p, PosModifier m) =>
                unawaited(_onQuickSize(p, m)),
          ),
        ),
      ],
    );
  }

  /// [tight]: a 1024 px till, where the quantities would not all fit beside the channel.
  Widget _header(
    CounterController ctl, {
    required bool phone,
    required bool tight,
  }) {
    final PosSession session = _scope.session;
    final bool hall = ctl.channel == PosChannel.hall;
    final Widget channel = SegmentedButton<PosChannel>(
      segments: <ButtonSegment<PosChannel>>[
        ButtonSegment<PosChannel>(
          value: PosChannel.takeaway,
          label: const Text('Olib ketish'),
          icon: phone || tight ? null : const Icon(Icons.shopping_bag_outlined),
        ),
        ButtonSegment<PosChannel>(
          value: PosChannel.hall,
          label: const Text('Zalda'),
          icon: phone || tight ? null : const Icon(Icons.restaurant_outlined),
        ),
      ],
      selected: <PosChannel>{hall ? PosChannel.hall : PosChannel.takeaway},
      onSelectionChanged: ctl.editable || ctl.stage == CounterStage.done
          ? (Set<PosChannel> s) => unawaited(ctl.setChannel(s.first))
          : null,
    );
    final Widget quantity = PosQuickQuantityBar(
      value: ctl.multiplier,
      compact: phone || tight,
      onChanged: ctl.setMultiplier,
    );
    // Review L: a guest comes back with a receipt (a copy, a refund)
    final Widget closed = IconButton(
      key: const ValueKey<String>('counter-closed'),
      tooltip: 'Bugun yopilgan buyurtmalar',
      onPressed: () => unawaited(
        CashierRoutes.push<void>(context, const ClosedOrdersPage()),
      ),
      icon: const Icon(Icons.manage_search_rounded),
    );
    final List<Widget> tools = <Widget>[
      if (phone && _board != null && !_board!.disabled)
        Badge(
          isLabelVisible: _board!.ready.isNotEmpty,
          label: Text('${_board!.ready.length}'),
          child: IconButton(
            key: const ValueKey<String>('counter-ready'),
            tooltip: 'Tayyor raqamlar',
            onPressed: () => unawaited(_openReadySheet()),
            icon: const Icon(Icons.campaign_outlined),
          ),
        ),
      if (session.phoneMode &&
          session.shift != null &&
          (session.can(PosPermissions.closeShift) ||
              session.needsApproval(PosPermissions.closeShift)))
        IconButton(
          key: const ValueKey<String>('counter-close-shift'),
          tooltip: 'Smenani yopish (Z)',
          onPressed: () => unawaited(_closeShift()),
          icon: const Icon(Icons.lock_clock_outlined),
        ),
    ];
    if (phone) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Row(
            children: <Widget>[
              Expanded(child: channel),
              ...tools,
            ],
          ),
          const SizedBox(height: 8),
          // Beside the quantities, which scroll: the channel's names keep their width on a small phone
          Row(
            children: <Widget>[
              Expanded(child: quantity),
              closed,
            ],
          ),
        ],
      );
    }
    return Row(
      children: <Widget>[
        channel,
        const SizedBox(width: 12),
        Expanded(child: quantity),
        closed,
        ...tools,
      ],
    );
  }

  Widget _shiftBanner(PosSession session, {required bool phone}) {
    final bool can =
        session.can(PosPermissions.openShift) ||
        session.needsApproval(PosPermissions.openShift);
    final Widget? button = can
        ? RzButton(
            key: const ValueKey<String>('counter-open-shift'),
            label: 'Smenani ochish',
            icon: Icons.play_arrow_rounded,
            variant: phone
                ? RzButtonVariant.primary
                : RzButtonVariant.secondary,
            size: phone ? RzButtonSize.lg : RzButtonSize.md,
            fullWidth: phone,
            loading: _openingShift,
            onPressed: _openingShift ? null : () => unawaited(_openShift()),
          )
        : null;
    const String text =
        "Smena ochilmagan: to'lov olish uchun avval smenani oching.";
    if (!phone) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
        child: NoticeBanner(
          message: text,
          tone: StatusTone.warning,
          action: button,
        ),
      );
    }
    // Phone: the message, then one big button (one tap opens the shift in the phone mode)
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          const NoticeBanner(message: text, tone: StatusTone.warning),
          if (button != null) ...<Widget>[const SizedBox(height: 8), button],
        ],
      ),
    );
  }

  Widget _announcementBanner(ReadyAnnouncement a) {
    final RzColors c = context.rz;
    return Semantics(
      liveRegion: true,
      label: a.text,
      child: Container(
        key: const ValueKey<String>('ready-announcement'),
        margin: const EdgeInsets.fromLTRB(12, 12, 12, 0),
        padding: const EdgeInsets.fromLTRB(16, 10, 8, 10),
        decoration: BoxDecoration(
          color: Color.alphaBlend(c.successSoft, c.surface),
          borderRadius: BorderRadius.circular(RzRadius.card),
          border: Border.all(color: c.success),
        ),
        child: Row(
          children: <Widget>[
            Icon(Icons.campaign_rounded, color: c.successSoftFg, size: 32),
            const SizedBox(width: 12),
            Text(
              '${a.number}',
              style: RzType.display.copyWith(
                color: c.successSoftFg,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                a.recall ? 'Qayta chaqirildi' : 'Tayyor — mijozni chaqiring',
                style: RzType.headline.copyWith(color: c.successSoftFg),
              ),
            ),
            IconButton(
              tooltip: 'Yopish',
              onPressed: _board?.dismissAnnouncement,
              icon: const Icon(Icons.close_rounded),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openReadySheet() {
    final PosScope scope = _scope;
    final CounterReadyBoard board = _board!;
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (BuildContext sheet) => PosScope(
        services: scope.services,
        realtime: scope.realtime,
        navigate: scope.navigate,
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(sheet).height * 0.7,
          ),
          child: _ReadyList(board: board, kds: _kds, showEmpty: true),
        ),
      ),
    );
  }

  // --- savat ----------------------------------------------------------------------------------------------------------

  Widget _cart(
    CounterController ctl, {
    required bool phone,
    VoidCallback? onPay,
    VoidCallback? onCancel,
  }) {
    if (ctl.stage == CounterStage.done) {
      return SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: _doneView(ctl, phone: phone),
      );
    }
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) => _openCart(
        ctl,
        phone: phone,
        low: box.maxHeight < MediaQuery.textScalerOf(context).scale(_lowCart),
        onPay: onPay,
        onCancel: onCancel,
      ),
    );
  }

  /// Under this height the queue number and the note of a waiting sale scroll with its dishes: with the ready list
  /// above, a 600 px till had no room left for the dishes.
  static const double _lowCart = 480;

  Widget _openCart(
    CounterController ctl, {
    required bool phone,
    required bool low,
    VoidCallback? onPay,
    VoidCallback? onCancel,
  }) {
    final RzColors c = context.rz;
    final bool waiting = ctl.stage == CounterStage.awaitingPayment;
    final PosOrder? order = ctl.order;
    // The list has 8 px of its own
    final double side = low ? 8 : 16;
    final List<Widget> head = <Widget>[
      if (ctl.number != null)
        Padding(
          padding: EdgeInsets.symmetric(horizontal: side),
          child: PosQueueNumberCard(
            number: '${ctl.number}',
            orderLabel: counterOrderLabel(
              ctl.channel,
              tableLabel: ctl.tableLabel,
            ),
            dense: true,
          ),
        ),
      Padding(
        padding: EdgeInsets.fromLTRB(side, 8, side, 0),
        child: Text(
          "Buyurtma ochildi va oshxonaga yuborildi. To'lovni oling yoki mijoz voz kechsa bekor qiling.",
          style: RzType.footnote.copyWith(color: c.fgMuted),
        ),
      ),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 8, 4),
          child: Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  waiting ? "To'lov kutilmoqda" : 'Savat',
                  style: RzType.title.copyWith(color: c.fg),
                ),
              ),
              if (!waiting && !ctl.isEmpty)
                Tooltip(
                  message: 'Tozalash (Ctrl+N)',
                  child: TextButton.icon(
                    key: const ValueKey<String>('counter-clear'),
                    onPressed: ctl.editable || ctl.openUnknown
                        ? ctl.clear
                        : null,
                    icon: const Icon(Icons.delete_sweep_outlined),
                    label: const Text('Tozalash'),
                  ),
                ),
            ],
          ),
        ),
        if (waiting && !low) ...head,
        Expanded(
          child: waiting && order != null
              ? ListView(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  children: <Widget>[
                    if (low) ...head,
                    for (final PosOrderItem i in order.activeItems)
                      PosOrderLineTile(
                        quantityLabel: i.quantity.label(i.unit),
                        name: i.displayName,
                        // P6-31: a combo's parts, without prices
                        parts: i.isCombo
                            ? comboPartLines(i.comboParts)
                            : setPartLines(i.setParts),
                        modifiers: itemModifierLabels(i),
                        amount: i.totalPrice,
                      ),
                    ..._takeawayRows(ctl, waiting: true),
                  ],
                )
              : ctl.isEmpty
              ? EmptyState(
                  icon: Icons.touch_app_outlined,
                  title: "Savat bo'sh",
                  message: phone ? "Taomni bosing: har bosish +1." : "Menyudan taomni bosing: har bosish +1. Ko'proq bo'lsa — avval ×2…×10.",
                )
              : _cartKeys(
                  ctl,
                  ListView(
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    children: <Widget>[
                      for (final DraftLine l in ctl.lines)
                        _showSelected && l.key == _selectedLine
                            ? DecoratedBox(
                                key: ValueKey<String>('cart-selected-${l.key}'),
                                position: DecorationPosition.foreground,
                                decoration: BoxDecoration(
                                  border: Border.all(color: c.brand, width: 2),
                                  borderRadius: BorderRadius.circular(
                                    RzRadius.control,
                                  ),
                                ),
                                child: _lineTile(ctl, l),
                              )
                            : _lineTile(ctl, l),
                      ..._takeawayRows(ctl, waiting: false),
                    ],
                  ),
                ),
        ),
        Container(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
          decoration: BoxDecoration(
            color: c.surface,
            border: Border(top: BorderSide(color: c.line)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              // P6-25 (`table_service`): the guest's table plate — the dish is carried to that table
              if (_scope.session.hasModule(PosModule.tableService)) ...<Widget>[
                if (waiting)
                  (ctl.tableLabel ?? '').isEmpty
                      ? const SizedBox.shrink()
                      : Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Row(
                            children: <Widget>[
                              Icon(
                                Icons.table_restaurant_outlined,
                                color: c.fgMuted,
                              ),
                              const SizedBox(width: 8),
                              Text(
                                'Stol ${ctl.tableLabel}',
                                key: const ValueKey<String>('counter-plate'),
                                style: RzType.headline.copyWith(color: c.fg),
                              ),
                            ],
                          ),
                        )
                else
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: TextField(
                      key: const ValueKey<String>('counter-table-label'),
                      controller: _plate,
                      enabled: ctl.editable,
                      maxLength: 20,
                      textInputAction: TextInputAction.done,
                      decoration: const InputDecoration(
                        labelText: 'Stol raqami',
                        hintText: "Tablichka raqami (ixtiyoriy)",
                        prefixIcon: Icon(Icons.table_restaurant_outlined),
                        counterText: '',
                        isDense: true,
                      ),
                      onChanged: ctl.setTableLabel,
                    ),
                  ),
              ],
              PosTotalsPanel(
                lines: const <PosTotalsLine>[],
                totalLabel: waiting ? "To'lanadi" : 'Jami (taxminan)',
                total: ctl.total,
              ),
              const SizedBox(height: 12),
              Tooltip(
                message: "To'lash (F8)",
                child: RzButton(
                  key: ValueKey<String>(
                    phone ? 'counter-pay-sheet' : 'counter-pay',
                  ),
                  label: "To'lash",
                  icon: Icons.payments_outlined,
                  size: RzButtonSize.lg,
                  fullWidth: true,
                  loading: ctl.busy,
                  onPressed: _canPay(ctl)
                      ? (onPay ?? () => unawaited(_pay()))
                      : null,
                ),
              ),
              if (waiting) ...<Widget>[
                const SizedBox(height: 8),
                RzButton(
                  key: const ValueKey<String>('counter-cancel'),
                  label: 'Bekor qilish',
                  icon: Icons.cancel_outlined,
                  variant: RzButtonVariant.ghost,
                  fullWidth: true,
                  onPressed: ctl.busy
                      ? null
                      : (onCancel ?? () => unawaited(_cancelSale())),
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }

  /// P6-34: savat ostida — olib ketish vaqti ("Vaqtga") va qadoq qatorlari ("Olib tashlash", "Qaytarish").
  List<Widget> _takeawayRows(CounterController ctl, {required bool waiting}) =>
      <Widget>[
        if (ctl.canSchedule || ctl.pickupAt != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(8, 8, 8, 0),
            child: Align(
              alignment: Alignment.centerLeft,
              child: PickupTimeButton(
                label: ctl.pickupLabel,
                waiting: ctl.pickupWaiting,
                onPressed: ctl.canSchedule && !ctl.busy
                    ? () => unawaited(_pickTime())
                    : null,
              ),
            ),
          ),
        if (ctl.packagingLines.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(8, 8, 8, 0),
            child: PackagingLinesView(
              lines: ctl.packagingLines,
              estimate: !waiting,
              locked: ctl.packagingLocked,
              onRemove: ctl.busy
                  ? null
                  : (PosPackagingLine l) => unawaited(_removePackaging(l)),
              onRestore: ctl.busy
                  ? null
                  : (PosPackagingLine l) => unawaited(
                      ctl.restorePackaging(l.ruleId, approve: _approve),
                    ),
            ),
          ),
      ];

  Widget _lineTile(CounterController ctl, DraftLine l) {
    final Widget tile = _lineRow(ctl, l);
    // P6-32: the quick modifiers right on the line (sizes, "Muzsiz")
    if (l.combo != null || quickGroupsOf(l.product).isEmpty) return tile;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        tile,
        QuickModifierBar(
          key: ValueKey<String>('cart-quick-${l.key}'),
          product: l.product,
          selected: l.modifiers,
          availability: ctl.catalog?.availability,
          enabled: ctl.editable,
          keyPrefix: 'cart-${l.key}-mod',
          onChanged: (Map<String, int> m) => ctl.setModifiers(l.key, m),
        ),
      ],
    );
  }

  Widget _lineRow(CounterController ctl, DraftLine l) => PosOrderLineTile(
    key: ValueKey<String>('cart-${l.key}'),
    quantityLabel: l.quantity.label(l.variant.unit),
    name: l.name,
    // P6-15: a kompleks shows its parts; P6-31: a combo its picks (a tap changes them)
    parts: l.combo != null ? l.comboParts : setPartLines(l.product.setParts),
    modifiers: l.combo != null || quickGroupsOf(l.product).isEmpty
        ? l.modifierLabels
        : l.dialogModifierLabels,
    amount: l.estimate,
    amountBelow: true,
    onTap: l.combo != null && ctl.editable
        ? () => unawaited(_editCombo(l))
        : null,
    trailing: l.variant.unit.isMeasured
        ? IconButton(
            tooltip: 'Olib tashlash',
            onPressed: () => ctl.remove(l.key),
            icon: const Icon(Icons.delete_outline),
          )
        : Row(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              IconButton(
                key: ValueKey<String>('cart-minus-${l.key}'),
                tooltip: 'Kamaytirish (Ctrl+Minus)',
                onPressed: () => ctl.step(l.key, -1),
                icon: Icon(
                  l.quantity <= PosQuantity.one
                      ? Icons.delete_outline
                      : Icons.remove,
                ),
              ),
              IconButton(
                key: ValueKey<String>('cart-plus-${l.key}'),
                tooltip: "Ko'paytirish (Ctrl+Plus)",
                onPressed: () => ctl.step(l.key, 1),
                icon: const Icon(Icons.add),
              ),
            ],
          ),
  );

  Widget _doneView(CounterController ctl, {required bool phone}) {
    final RzColors c = context.rz;
    final CounterReceipt r = ctl.receipt!;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Row(
          children: <Widget>[
            Icon(Icons.check_circle_rounded, color: c.success, size: 28),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                "To'landi: ${r.total.format()}",
                style: RzType.title.copyWith(color: c.fg),
              ),
            ),
          ],
        ),
        if (r.change.isPositive)
          Row(
            children: <Widget>[
              Text('Qaytim', style: RzType.headline.copyWith(color: c.fgMuted)),
              const SizedBox(width: 12),
              Expanded(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.centerRight,
                  child: Text(
                    r.change.format(),
                    key: const ValueKey<String>('paid-change'),
                    style: RzType.display.copyWith(
                      color: c.successSoftFg,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ),
            ],
          ),
        const SizedBox(height: 12),
        if (r.fiscalPending) ...<Widget>[
          NoticeBanner(
            key: const ValueKey<String>('counter-fiscal-wait'),
            message: r.refused != null
                ? refusedReceiptText(r.refused!)
                : r.fiscalFailed
                ? "Fiskal chek chiqmadi. Pul olingan, qayta olmang. «Navbat»da «Qayta urinish»ni bosing."
                : "Fiskal chek kutilmoqda. Pul olingan, qayta olmang. Sotuv «Navbat»da turadi.",
            icon: r.fiscalFailed
                ? Icons.warning_amber_rounded
                : Icons.hourglass_top_rounded,
          ),
          const SizedBox(height: 12),
        ],
        if (r.number != null)
          PosQueueNumberCard(
            number: '${r.number}',
            label: 'Navbat raqami',
            orderLabel: (r.order.tableLabel ?? '').trim().isNotEmpty
                ? counterOrderLabel(
                    r.order.posChannel ?? ctl.channel,
                    tableLabel: r.order.tableLabel,
                  )
                : r.ticket?.orderLabel ??
                      counterOrderLabel(r.order.posChannel ?? ctl.channel),
            message: (r.order.tableLabel ?? '').trim().isNotEmpty
                ? 'Taom ${r.order.tableLabel!.trim()}-stolga olib boriladi.'
                : r.ticket?.message ??
                      "Buyurtma tayyor bo'lganda raqam chaqiriladi.",
          ),
        const SizedBox(height: 16),
        Tooltip(
          message: 'Keyingi mijoz (F4)',
          child: RzButton(
            key: const ValueKey<String>('counter-next'),
            label: 'Keyingi mijoz',
            icon: Icons.arrow_forward_rounded,
            size: RzButtonSize.lg,
            fullWidth: true,
            onPressed: ctl.nextCustomer,
          ),
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          alignment: WrapAlignment.center,
          children: <Widget>[
            if (r.number != null)
              TextButton.icon(
                key: const ValueKey<String>('counter-talon'),
                onPressed: () => unawaited(printTalon(context, r)),
                icon: const Icon(Icons.confirmation_number_outlined),
                label: const Text('Talonni chop etish'),
              ),
            // P6-32: the stickers again (a cup spilled, the printer jammed)
            if (_labels.settings != null)
              TextButton.icon(
                key: const ValueKey<String>('counter-labels'),
                onPressed: () => unawaited(
                  showLabelSheet(
                    context,
                    labels: _labels,
                    batch: _labels.forOrder(r.order, number: r.number),
                  ),
                ),
                icon: const Icon(Icons.local_offer_outlined),
                label: const Text('Stikerlar'),
              ),
            TextButton.icon(
              key: const ValueKey<String>('counter-receipt'),
              onPressed: () => unawaited(showCounterReceipt(context, r)),
              icon: const Icon(Icons.receipt_long_outlined),
              label: const Text('Chekni ko\'rsatish'),
            ),
          ],
        ),
        if (!phone)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text(
              'Keyingi taomni bossangiz ham yangi mijoz boshlanadi.',
              textAlign: TextAlign.center,
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          ),
      ],
    );
  }
}

/// "Tayyor" ro'yxati: tayyor raqamlar ("Berildi", "Qayta chaqirish") va KDS'siz kassada tayyorlanayotganlar
/// ("Tayyor").
class _ReadyList extends StatelessWidget {
  const _ReadyList({
    required this.board,
    required this.kds,
    this.showEmpty = false,
  });

  final CounterReadyBoard board;
  final bool kds;
  final bool showEmpty;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: board,
    builder: (BuildContext context, _) {
      final RzColors c = context.rz;
      final DateTime now = PosScope.of(context).services.now();
      String waited(DateTime? since) {
        if (since == null) return '';
        final int m = now.difference(since).inMinutes;
        return m < 1 ? 'hozir' : '$m daq';
      }

      final List<PosQueueEntry> preparing = kds
          ? const <PosQueueEntry>[]
          : board.preparing;
      return Material(
        color: c.surface2,
        child: ListView(
          key: const ValueKey<String>('ready-list'),
          shrinkWrap: true,
          padding: const EdgeInsets.all(12),
          children: <Widget>[
            Text(
              board.ready.isEmpty
                  ? 'Tayyor raqam yo\'q'
                  : 'Tayyor: ${board.ready.length}',
              style: RzType.headline.copyWith(color: c.fg),
            ),
            if (board.ready.isEmpty && showEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  'Oshxona taomni tayyor deb belgilaganda raqam shu yerda chiqadi va ovoz chalinadi.',
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ),
            for (final PosQueueEntry e in board.ready)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: PosReadyNumberTile(
                  key: ValueKey<String>('ready-${e.number}'),
                  number: '${e.number}',
                  detail: <String>[
                    'Tayyor${e.readyAt == null ? '' : ' · ${waited(e.readyAt)}'}',
                    if (e.callCount > 0) '${e.callCount} marta chaqirildi',
                  ].join(' · '),
                  busy: board.isBusy(e.orderUuid),
                  onCall: () => unawaited(board.call(e)),
                  onHanded: () => unawaited(board.handed(e)),
                ),
              ),
            // Review L: online pickups to be paid in cash; the hand-over never waits for it
            for (final PosQueueEntry e in <PosQueueEntry>[
              ...board.ready,
              ...board.preparing,
            ])
              if (e.tillUnpaid)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: RzButton(
                    key: ValueKey<String>('ready-pay-${e.number}'),
                    label: '${e.number}-raqam: pulni olish',
                    icon: Icons.payments_rounded,
                    variant: RzButtonVariant.secondary,
                    onPressed: () => unawaited(
                      takeOnlineMoney(
                        context,
                        e.orderUuid,
                      ).then((_) => board.refresh()),
                    ),
                  ),
                ),
            if (preparing.isNotEmpty) ...<Widget>[
              const SizedBox(height: 12),
              Text(
                'Tayyorlanmoqda: ${preparing.length}',
                style: RzType.headline.copyWith(color: c.fg),
              ),
              for (final PosQueueEntry e in preparing)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: PosReadyNumberTile(
                    key: ValueKey<String>('preparing-${e.number}'),
                    number: '${e.number}',
                    ready: false,
                    detail: 'Kutmoqda · ${waited(e.openedAt)}',
                    busy: board.isBusy(e.orderUuid),
                    onReady: () => unawaited(board.markReady(e)),
                  ),
                ),
            ],
          ],
        ),
      );
    },
  );
}
