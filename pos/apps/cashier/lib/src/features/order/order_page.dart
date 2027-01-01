import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../counter/counter_format.dart';
import '../../shell/approval_dialog.dart';
import '../../shell/limited_mode.dart';
import '../../shell/pos_scope.dart';
import '../../printing/kitchen_ticket_service.dart';
import '../../printing/label_printing.dart';
import '../../shell/routes.dart';
import '../banquets/banquet_settlement_page.dart';
import 'combo_sheet.dart';
import 'discount_dialog.dart';
import 'frequent_items.dart';
import 'kitchen_tickets.dart';
import 'line_dialogs.dart';
import 'menu_panel.dart';
import 'merge_dialog.dart';
import 'order_controller.dart';
import 'order_dialogs.dart';
import 'order_draft.dart';
import 'order_format.dart';
import 'order_opener.dart';
import 'order_panel.dart';
import 'restaurant_widgets.dart';
import 'takeaway_widgets.dart';

/// Buyurtma muharriri: chapda menyu (kategoriyalar, katta tugmalar, qozon qoldig'i, qidiruv, "tez-tez"), o'ngda
/// buyurtma (bosqichlar, yangi bosqich, choy-non tugmalari, jami, amallar).
///
/// Mavjud buyurtma ([orderUuid]); joyda yangisi ([tableId]: avval mehmonlar oynasi); ikkalasi `null` — tez kassa
/// (stolsiz yoki olib ketish: birinchi "Yuborish"/"Saqlash" buyurtmani ochadi).
///
/// Tezlik: ochiq buyurtmaga 3 ta taomni qo'shib oshxonaga yuborish — 4 bosish (3 taom + "Yuborish"); kg taom
/// qo'shilsa — klaviaturada tez tugma va "Qo'shish" (yana 2 bosish).
class OrderPage extends StatefulWidget {
  const OrderPage({
    super.key,
    this.orderUuid,
    this.tableId,
    this.placeTitle,
    this.banquetEvent,
  });

  final String? orderUuid;
  final int? tableId;

  /// P6-54: sarlavhadagi joy nomi o'rniga (tadbir kuni buyurtmasi — tadbir nomi).
  final String? placeTitle;

  /// P6-54 (C1): the order is a banquet event's day order: it is billed and paid only through the event's final
  /// settlement (one bill, one sale receipt, the advances offset), so "Schyot" gives way to "Yakuniy hisob". The server
  /// refuses a direct bill or payment with 409 `banquet_settle_first` either way.
  final PosBanquetEvent? banquetEvent;

  @override
  State<OrderPage> createState() => _OrderPageState();
}

class _OrderPageState extends State<OrderPage> {
  OrderController? _ctl;
  PosRefreshScheduler? _scheduler;
  StreamSubscription<OrderNotice>? _noticeSub;
  StreamSubscription<PosEvent>? _menuSub;
  bool _opening = false;
  bool _showMenu = true;

  /// F2: the dish search.
  final FocusNode _searchFocus = FocusNode();

  PosScope get _scope => PosScope.of(context);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_ctl != null || _opening) return;
    if (widget.orderUuid == null && widget.tableId != null) {
      _opening = true;
      WidgetsBinding.instance.addPostFrameCallback((_) => _openForTable());
      return;
    }
    _start(widget.orderUuid);
  }

  Future<void> _openForTable() async {
    final OpenTarget target =
        openTargetFromBootstrap(_scope.session.bootstrap, widget.tableId!) ??
        OpenTarget(tableId: widget.tableId!, name: '${widget.tableId}-joy');
    final PosOrder? order = await openTableOrder(context, target: target);
    if (!mounted) return;
    if (order == null) {
      Navigator.of(context).maybePop();
      return;
    }
    setState(() {
      _opening = false;
      _start(order.uuid);
    });
  }

  void _start(String? uuid) {
    final PosScope scope = _scope;
    final OrderController ctl = OrderController(
      data: scope.data,
      tickets: KitchenTickets(
        printing: scope.printing,
        bootstrap: () => scope.session.bootstrap,
        now: scope.services.now,
      ),
      frequent: FrequentItems.of(scope.data),
      orderUuid: uuid,
      labels: CashierLabels(
        printing: scope.printing,
        bootstrap: () => scope.session.bootstrap,
        catalog: () => _ctl?.catalog,
        now: scope.services.now,
      ),
    );
    _ctl = ctl;
    _noticeSub = ctl.notices.listen(_showNotice);
    unawaited(ctl.load());
    _scheduler = PosRefreshScheduler(
      realtime: scope.realtime,
      pollInterval: scope.services.pollInterval,
      livePollInterval: scope.services.livePollInterval,
      eventFilter: (PosEvent e) => ctl.uuid != null && e.orderUuid == ctl.uuid,
      // M2 fix round 2: this order's events only, paced briefly (the cashier's own actions read at once)
      pacing: RefreshPacing.order,
      onRefresh: (_) => ctl.refresh(),
    )..start();
    _menuSub = scope.realtime?.events.listen((PosEvent e) {
      if (e is PosMenuAvailabilityChanged) {
        unawaited(ctl.refreshAvailability());
      }
    });
  }

  @override
  void dispose() {
    unawaited(_scheduler?.dispose());
    unawaited(_noticeSub?.cancel());
    unawaited(_menuSub?.cancel());
    _ctl?.dispose();
    _searchFocus.dispose();
    super.dispose();
  }

  void _showNotice(OrderNotice n) {
    if (!mounted) return;
    if (n.unavailableItem != null) {
      unawaited(_unavailable(n.unavailableItem!, n.message));
      return;
    }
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

  /// Wave X: the kitchen will not get this pre-ordered line (422 `item_unavailable`): the cashier removes it, or
  /// removes it and picks another dish from the menu.
  Future<void> _unavailable(PosOrderItem item, String reason) async {
    final OrderController ctl = _ctl!;
    final String? choice = await showDialog<String>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        key: const ValueKey<String>('item-unavailable-dialog'),
        title: Text('${item.displayName}: mavjud emas'),
        content: SizedBox(
          width: 440,
          child: Text(
            "$reason\n\nHech narsa oshxonaga yuborilmadi. Bu taomni olib tashlang yoki boshqasiga almashtiring, "
            "keyin qayta yuboring.",
          ),
        ),
        actions: <Widget>[
          RzButton(
            label: 'Yopish',
            variant: RzButtonVariant.ghost,
            onPressed: () => Navigator.pop(context),
          ),
          RzButton(
            key: const ValueKey<String>('unavailable-replace'),
            label: 'Almashtirish',
            variant: RzButtonVariant.secondary,
            onPressed: () => Navigator.pop(context, 'replace'),
          ),
          RzButton(
            key: const ValueKey<String>('unavailable-remove'),
            label: 'Olib tashlash',
            variant: RzButtonVariant.danger,
            onPressed: () => Navigator.pop(context, 'remove'),
          ),
        ],
      ),
    );
    if (choice == null || !mounted) return;
    // The line was never sent: no kitchen mark; the reason is the server's own
    final bool ok = await ctl.voidItem(
      item,
      reason: 'Mavjud emas',
      approve: _approve,
    );
    if (!ok || !mounted || choice != 'replace') return;
    _searchFocus.requestFocus();
    // After the controller's own "Taom o'chirildi" (its notices arrive asynchronously): this one stays on top
    await Future<void>.delayed(Duration.zero);
    if (!mounted) return;
    _showNotice(
      const OrderNotice(
        "Olib tashlandi. O'rniga menyudan boshqa taom tanlang.",
      ),
    );
  }

  // --- menyu ---------------------------------------------------------------------------------------------------------

  Future<void> _onProductTap(PosProduct p) async {
    final OrderController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    // P6-31: a combo opens its slot sheet
    if (p.isCombo) {
      final ComboSheetResult? r = await showComboSheet(
        context,
        product: p,
        variant: v,
        catalog: cat,
      );
      if (r == null || !mounted) return;
      ctl.addLine(p, v, PosQuantity.whole(r.quantity), combo: r.choice);
      return;
    }
    var qty = v.minimum;
    if (v.unit.isMeasured) {
      final PosQuantity? q = await showQuantityKeypad(
        context,
        title: p.name,
        variant: v,
        batch: cat.batchFor(v),
      );
      if (q == null || !mounted) return;
      qty = q;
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
    ctl.addLine(p, v, qty, modifiers: mods);
  }

  /// P6-32: hajm tugmasi (menyu tugmasida): taom shu hajm bilan, bir bosishda.
  Future<void> _onQuickSize(PosProduct p, PosModifier size) async {
    final OrderController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    final PosModifierGroup group = sizeGroupOf(p)!;
    Map<String, int> mods = toggleQuickModifier(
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
      mods = chosen;
    }
    ctl.addLine(p, v, v.minimum, modifiers: mods);
  }

  /// P6-34: qadoq qatorini olib tashlash (sabab bilan) yoki qaytarish.
  Future<void> _onPackaging(PosPackagingLine l) async {
    final OrderController ctl = _ctl!;
    if (l.removed) {
      await ctl.restorePackaging(l.ruleId, approve: _approve);
      return;
    }
    final String? reason = await askPackagingReason(context, l);
    if (reason == null || !mounted) return;
    await ctl.removePackaging(l.ruleId, reason, approve: _approve);
  }

  /// P6-34: "Vaqtga" — olib ketish buyurtmasining vaqti (oshxonaga chiqqunicha o'zgaradi).
  Future<void> _onPickup() async {
    final OrderController ctl = _ctl!;
    final PickupPick? pick = await showPickupSlots(
      context,
      load: ctl.takeaway.slots,
      current: pickupTimeLabel(ctl.order?.pickup),
    );
    if (pick == null || !mounted) return;
    await ctl.setPickupTime(pick.slot?.at, approve: _approve);
  }

  Future<void> _onProductLongPress(PosProduct p) async {
    final OrderController ctl = _ctl!;
    final PosCatalog cat = ctl.catalog!;
    final PosVariant? v =
        p.singleVariant ??
        await showVariantPicker(context, product: p, catalog: cat);
    if (v == null || !mounted || !cat.isVariantAvailable(v)) return;
    final LineEdit? e = await showLineEditor(
      context,
      title: p.name,
      product: p,
      variant: v,
      quantity: v.minimum,
      availability: cat.availability,
      isNew: true,
    );
    if (e == null || e.remove) return;
    ctl.addLine(
      p,
      v,
      e.quantity,
      modifiers: e.modifiers,
      note: e.note,
      seatNo: e.seatNo,
      fireMode: e.fireMode,
    );
  }

  Future<void> _onDraftTap(DraftLine l) async {
    final OrderController ctl = _ctl!;
    // P6-31: a combo line changes its picks and count in the combo sheet
    final PosCatalog? cat = ctl.catalog;
    if (l.combo != null && cat != null && l.product.isCombo) {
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
      return;
    }
    final LineEdit? e = await showLineEditor(
      context,
      title: l.name,
      product: l.product,
      variant: l.variant,
      quantity: l.quantity,
      modifiers: l.modifiers,
      note: l.note,
      seatNo: l.seatNo,
      fireMode: l.fireMode,
      availability: ctl.catalog?.availability,
    );
    if (e == null) return;
    if (e.remove) {
      ctl.removeLine(l.key);
      return;
    }
    ctl.updateLine(
      l.key,
      quantity: e.quantity,
      modifiers: e.modifiers,
      note: e.note,
      seatNo: e.seatNo,
      fireMode: e.fireMode,
    );
  }

  // --- buyurtma amallari --------------------------------------------------------------------------------------------

  Future<void> _onItemTap(PosOrderItem item) async {
    final OrderController ctl = _ctl!;
    final PosSession session = _scope.session;
    final LineAction? a = await showLineActions(
      context,
      item: item,
      open: ctl.isOpen,
      // P6-25: a waiting line is always weighed (the module only gates new ones); a weighed one again with the module
      weigh:
          item.awaitingWeight ||
          (item.weightStatus == PosWeightStatus.weighed &&
              session.hasModule(PosModule.weightLater)),
      // P6-24: the guest (seat) of the line, for the split by guest
      seat:
          session.hasModule(PosModule.guestSplit) &&
          ctl.channel == PosChannel.hall,
      // Review L (LH 7): a line the server knows, of a hall order
      move: ctl.channel == PosChannel.hall && item.id > 0,
    );
    if (a == null || !mounted) return;
    switch (a) {
      case LineAction.sendNow:
        await ctl.sendItems(<int>[item.id], approve: _approve);
      case LineAction.served:
        await ctl.markServed(item, approve: _approve);
      case LineAction.voidLine:
        await _void(item);
      case LineAction.move:
        await _moveItem(item);
      case LineAction.weigh:
        final PosQuantity? q = await showWeightDialog(context, item: item);
        if (q == null || !mounted) return;
        await ctl.setWeight(item, q, approve: _approve);
      case LineAction.seat:
        final (int?,)? picked = await showSeatPicker(
          context,
          item: item,
          guests: ctl.order?.guestsCount,
        );
        if (picked == null || !mounted || picked.$1 == item.seatNo) return;
        await ctl.setSeat(item, picked.$1, approve: _approve);
    }
  }

  /// Review L (LH 7): one dish (or a part of it) to another table. The two bills are the server's, so without it the
  /// cashier is told at once, before choosing a table.
  Future<void> _moveItem(PosOrderItem item) async {
    final OrderController ctl = _ctl!;
    if (ctl.refuseMoveOffline()) return;
    final MoveItemChoice? to = await showMoveItemDialog(
      context,
      item: item,
      orderUuid: ctl.uuid!,
      currentTableId: ctl.order?.table?.id,
      loadFloor: _scope.data.floor.load,
    );
    if (to == null || !mounted) return;
    final KitchenTicketService paper = _scope.services.kitchenTickets;
    final PosItemMove? moved = await ctl.moveItem(
      item,
      to,
      approve: _approve,
      confirmLost: (PosMergePreview lost) async =>
          mounted &&
          await confirmMoveLoses(context, item: item, to: to, lost: lost),
    );
    // The kitchen's "KO'CHIRILDI": the server knows which stations have the dish on paper, and this till prints them
    // now rather than when the live channel says so
    if (moved != null) unawaited(paper.catchUp());
    if (moved == null || !moved.sourceClosed || !mounted) return;
    // The emptied (or, F1, already paid) bill is closed: nothing left to do on this page (a new round not sent yet is kept)
    if (ctl.draft.isEmpty) unawaited(Navigator.of(context).maybePop());
  }

  Future<void> _void(PosOrderItem item) async {
    final OrderController ctl = _ctl!;
    final bool sent = item.wasSent;
    final bool needsReason = sent || (ctl.order?.billLocked ?? false);
    final ReasonResult? r = await showReasonDialog(
      context,
      title: "${item.displayName}: o'chirish",
      message: sent
          ? "Taom oshxonaga yuborilgan: sexga «O'CHIRILDI» cheki chiqadi. Menejer tasdig'i kerak bo'lishi mumkin."
          : null,
      presets: const <String>[
        'Xato kiritildi',
        'Mehmon voz kechdi',
        'Uzoq kutdi',
        'Taom sifatsiz',
      ],
      confirmLabel: "O'chirish",
      required: needsReason,
      // A cooked line (ready or served) is written off as waste: the server ignores `restock` for it
      askRestock:
          sent &&
          item.kitchenStatus != PosKitchenStatus.ready &&
          item.kitchenStatus != PosKitchenStatus.served,
    );
    if (r == null || !mounted) return;
    final bool ok = await ctl.voidItem(
      item,
      reason: r.reason.isEmpty ? null : r.reason,
      restock: r.restock == true ? true : null,
      approve: _approve,
    );
    if (!ok || !mounted) return;
    if (ctl.paidOut) {
      if (ctl.draft.isEmpty) unawaited(Navigator.of(context).maybePop());
      return;
    }
    if (!ctl.readyWithNothingLeft) return;
    // Wave S: the last line of a ready, unpaid counter order is gone. The order would stay `ready` with a total of 0:
    // its number on the customers' board, nothing to bill (409 nothing_to_bill). Offer the ordinary cancel: one
    // dialog (the cancel flow's reason dialog asks the question), not a question and then a second dialog
    // Wave V: offline the void went to the queue, but the cancel is not a queued operation (it needs the server and a
    // manager): the dialog could only end in "internet kerak". The controller has told the cashier instead
    if (ctl.offline) return;
    await _cancelOrder(emptied: true);
  }

  Future<void> _submit(bool send) async {
    final OrderController ctl = _ctl!;
    await ctl.submit(send: send, approve: _approve);
  }

  Future<void> _sendHeld() async {
    final OrderController ctl = _ctl!;
    final List<PosOrderItem> held = ctl.held;
    if (held.isEmpty) return;
    await ctl.sendItems(<int>[
      for (final PosOrderItem i in held) i.id,
    ], approve: _approve);
  }

  Future<void> _onCharge(PosChargeKind kind, bool waived) async {
    final OrderController ctl = _ctl!;
    if (waived) {
      await ctl.restoreCharge(kind, approve: _approve);
      return;
    }
    final ReasonResult? r = await showReasonDialog(
      context,
      title: '${kind.label}: olib tashlash',
      message: "Sabab jurnalga yoziladi va biznes egasiga xabar boradi. Menejer tasdig'i kerak bo'lishi mumkin.",
      presets: const <String>[
        "Mehmon e'tirozi",
        "Xizmat ko'rsatilmadi",
        'Doimiy mijoz',
        'Menejer qarori',
      ],
      confirmLabel: 'Olib tashlash',
    );
    if (r == null || !mounted) return;
    await ctl.waiveCharge(kind, r.reason, approve: _approve);
  }

  /// P3-37: chegirma oynasi; chegaradan ko'pi — server so'raganda menejer PIN'i ([withApproval]).
  Future<void> _discount() async {
    final OrderController ctl = _ctl!;
    final PosOrder? o = ctl.order;
    if (o == null) return;
    final DiscountRules rules = DiscountRules.of(_scope.session);
    final mode = discountOfflineMode(
      limited: limitedMode(context),
      offline: _scope.data.offline,
      orderUuid: o.uuid,
    );
    if (!mode.allowed) return;
    final DiscountInput? d = await showDiscountDialog(
      context,
      order: o,
      unlimited: rules.unlimited,
      limitHundredths: rules.limitHundredths,
      offline: mode.offline,
    );
    if (d == null || !mounted) return;
    await ctl.discount(d.kind, d.value, reason: d.reason, approve: _approve);
  }

  /// P6-43: promo-kod (onlayn; internetsiz — oddiy xabar).
  Future<void> _promo() async {
    final OrderController ctl = _ctl!;
    if (ctl.order == null) return;
    if (limitedMode(context)) {
      _showNotice(
        const OrderNotice(PosVoucherRepository.offlineMessage, error: true),
      );
      return;
    }
    final String? code = await showPromoDialog(context);
    if (code == null || !mounted) return;
    await ctl.applyPromo(code, approve: _approve);
  }

  Future<void> _removeDiscount() async {
    final OrderController ctl = _ctl!;
    final PosOrder? o = ctl.order;
    if (o == null) return;
    final String? promo = promoCodeOf(o);
    if (promo != null) {
      final bool ok = await confirmDialog(
        context,
        title: 'Promo-kod olib tashlansinmi?',
        message:
            '$promo (${o.discount.format()}) olib tashlanadi, jami qayta hisoblanadi.',
        confirmLabel: 'Olib tashlash',
        cancelLabel: 'Qolish',
      );
      if (!ok || !mounted) return;
      await ctl.removePromo(approve: _approve);
      return;
    }
    final bool ok = await confirmDialog(
      context,
      title: 'Chegirma olib tashlansinmi?',
      message:
          '${discountLabel(o)} (${o.discount.format()}) olib tashlanadi, jami qayta hisoblanadi.',
      confirmLabel: 'Olib tashlash',
      cancelLabel: 'Qolish',
    );
    if (!ok || !mounted) return;
    await ctl.removeDiscount(approve: _approve);
  }

  Future<void> _guests() async {
    final OrderController ctl = _ctl!;
    final int? n = await showGuestsDialog(
      context,
      initial: ctl.order?.guestsCount ?? ctl.draftGuests,
    );
    if (n == null || !mounted) return;
    if (ctl.isDraftOrder) {
      ctl.setDraftGuests(n);
      return;
    }
    await ctl.setGuests(n, approve: _approve);
  }

  Future<void> _move() async {
    final OrderController ctl = _ctl!;
    final FloorTable? t = await showMoveDialog(
      context,
      loadFloor: _scope.data.floor.load,
      currentTableId: ctl.order?.table?.id,
    );
    if (t == null || !mounted) return;
    await ctl.move(t, approve: _approve);
  }

  Future<void> _merge() async {
    final OrderController ctl = _ctl!;
    final FloorOrder? src = await showMergeDialog(
      context,
      loadFloor: _scope.data.floor.load,
      currentUuid: ctl.uuid!,
      now: _scope.services.now(),
    );
    if (src == null || !mounted) return;
    final bool ok = await confirmMerge(
      context,
      source: src,
      preview: _scope.data.orders.mergePreview(ctl.uuid!, sourceUuid: src.uuid),
    );
    if (!ok || !mounted) return;
    await ctl.merge(src, approve: _approve);
  }

  /// [emptied]: asked after the last line of a ready, unpaid order was voided (see [_void]); the same flow, worded
  /// as the question it then is, and "Qoldirish" leaves the order as it is.
  Future<void> _cancelOrder({bool emptied = false}) async {
    final OrderController ctl = _ctl!;
    final ReasonResult? r = await showReasonDialog(
      context,
      title: emptied
          ? 'Buyurtmani bekor qilasizmi?'
          : 'Buyurtmani bekor qilish',
      message: emptied
          ? "Buyurtmada taom qolmadi, lekin raqami «Tayyor» bo'lib mijozlar ekranida turibdi. Bekor qilinsa raqam ekrandan olinadi. Menejer tasdig'i kerak."
          : "Hamma taom o'chiriladi, oshxonaga yuborilganlari uchun «O'CHIRILDI» cheki chiqadi, joy bo'shaydi. Menejer tasdig'i kerak.",
      cancelLabel: emptied ? 'Qoldirish' : 'Bekor qilish',
      presets: const <String>[
        'Mehmonlar ketdi',
        'Xato ochildi',
        'Takroriy buyurtma',
      ],
      confirmLabel: 'Bekor qilish',
    );
    if (r == null || !mounted) return;
    final PosOrder? before = ctl.order;
    final bool ok = await ctl.cancel(r.reason, approve: _approve);
    if (!ok || !mounted) return;
    final PosOrder? after = ctl.order;
    if (before != null && after != null) {
      for (final PosOrderItem i in before.items) {
        final PosOrderItem? now = after.item(i.id);
        if (i.wasSent && !i.isVoid && now != null) {
          unawaited(ctl.tickets.printVoid(after, now));
        }
      }
    }
    if (mounted) Navigator.of(context).maybePop();
  }

  Future<void> _bill() async {
    final OrderController ctl = _ctl!;
    if (ctl.draft.isNotEmpty) {
      _showNotice(
        const OrderNotice(
          'Avval yangi taomlarni oshxonaga yuboring yoki saqlang: schyot faqat saqlangan taomlardan tuziladi.',
          error: true,
        ),
      );
      return;
    }
    final String? id = ctl.uuid;
    if (id == null) return;
    await CashierRoutes.openBilling<void>(context, orderUuid: id);
    if (mounted) unawaited(ctl.refresh());
  }

  /// C1: the event-day order goes to the final settlement instead of its own bill.
  Future<void> _settlement() async {
    final OrderController ctl = _ctl!;
    final PosBanquetEvent? event = widget.banquetEvent;
    if (event == null) return;
    if (ctl.draft.isNotEmpty) {
      _showNotice(
        const OrderNotice(
          'Avval yangi taomlarni oshxonaga yuboring yoki saqlang: yakuniy hisob faqat saqlangan taomlardan tuziladi.',
          error: true,
        ),
      );
      return;
    }
    await CashierRoutes.push<void>(
      context,
      BanquetSettlementPage(event: event),
    );
    if (mounted) unawaited(ctl.refresh());
  }

  Future<bool> _confirmLeave() async {
    final OrderController? ctl = _ctl;
    if (ctl == null || ctl.draft.isEmpty) return true;
    return confirmDialog(
      context,
      title: 'Yangi taomlar saqlanmagan',
      message:
          "Yangi qo'shilgan ${ctl.draft.length} ta taom saqlanmagan. Chiqsangiz, ular yo'qoladi.",
      confirmLabel: 'Chiqish',
      danger: true,
    );
  }

  // --- ko'rinish ------------------------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final OrderController? ctl = _ctl;
    if (ctl == null) {
      // Mehmonlar oynasi ochiq (aylanuvchi belgisiz: oyna ustida turadi)
      return Scaffold(
        appBar: AppBar(title: const Text('Yangi buyurtma')),
        body: const SizedBox.expand(),
      );
    }
    return ListenableBuilder(
      listenable: ctl,
      builder: (BuildContext context, _) => PopScope(
        canPop: ctl.draft.isEmpty,
        onPopInvokedWithResult: (bool didPop, Object? _) async {
          if (didPop) return;
          final NavigatorState nav = Navigator.of(context);
          if (await _confirmLeave()) {
            ctl.clearDraft();
            nav.pop();
          }
        },
        child: PosShortcutPage(
          actions: _pageActions(ctl),
          child: Scaffold(appBar: _appBar(ctl), body: _body(ctl)),
        ),
      ),
    );
  }

  // --- klaviatura -----------------------------------------------------------------------------------------------------

  Map<Type, Action<Intent>> _pageActions(
    OrderController ctl,
  ) => <Type, Action<Intent>>{
    PosSearchIntent: PosShortcutAction<PosSearchIntent>(
      (_) => _focusSearch(),
      enabled: () => ctl.catalog != null,
    ),
    PosSendHeldIntent: PosShortcutAction<PosSendHeldIntent>(
      (_) => unawaited(_sendHeld()),
      enabled: () => ctl.isOpen && ctl.held.isNotEmpty && !ctl.busy,
    ),
    // The same button as on screen: "Schyot", or "Yakuniy hisob" for an event's order
    PosOpenPaymentIntent: PosShortcutAction<PosOpenPaymentIntent>(
      (_) => unawaited(widget.banquetEvent == null ? _bill() : _settlement()),
      enabled: () {
        final PosOrder? o = ctl.order;
        return o != null &&
            !ctl.busy &&
            (widget.banquetEvent != null || o.weightPending == 0 || !o.isOpen);
      },
    ),
  };

  /// On a narrow screen the menu may be behind the order: shown first, then focused.
  void _focusSearch() {
    if (!_showMenu) setState(() => _showMenu = true);
    WidgetsBinding.instance
      ..addPostFrameCallback((_) {
        if (mounted) _searchFocus.requestFocus();
      })
      ..ensureVisualUpdate();
  }

  PreferredSizeWidget _appBar(OrderController ctl) {
    final RzColors c = context.rz;
    final PosOrder? o = ctl.order;
    final DateTime now = _scope.services.now();
    final String title =
        widget.placeTitle ??
        (o != null
            ? numberedPlace(
                orderPlaceLabel(o),
                o.table == null ? o.dailyNumber : null,
              )
            // An order that did not load is not a new quick sale
            : (ctl.uuid != null ? 'Buyurtma' : 'Tez kassa'));
    final List<String> facts = <String>[
      if (o?.hall != null && o?.table != null) ?o!.hall!.name,
      if (o?.table != null)
        if (o!.dailyNumber case final int n) orderNumberLabel(n),
      if (o?.shortCode != null) '#${o!.shortCode}',
      if (o?.waiter?.name != null) o!.waiter!.name!,
      if (o?.openedAt != null) formatOpenFor(now.difference(o!.openedAt!)),
    ];
    final bool hall = ctl.channel == PosChannel.hall;
    final bool canEdit = o != null && o.isOpen && !ctl.busy;
    // P3-31: offline only rounds, sending, unsent voids and the bill (POS_SPEC 5.1)
    final bool limited = limitedMode(context);
    final bool canChange = canEdit && !limited;
    // The same width where the body shows the menu or the order, not both: the actions do not fit beside the name
    final bool narrow = MediaQuery.sizeOf(context).width < 900;
    final List<_BarAction> bar = <_BarAction>[
      if (o != null && hall) ...<_BarAction>[
        _BarAction(
          id: 'move',
          label: "Ko'chirish",
          icon: Icons.open_with,
          reason: limited ? offlineOnlyReason : null,
          onPressed: canChange ? _move : null,
        ),
        _BarAction(
          id: 'merge',
          label: 'Birlashtirish',
          icon: Icons.call_merge,
          reason: limited ? offlineOnlyReason : null,
          onPressed: canChange ? _merge : null,
        ),
      ],
      if (o != null && DiscountRules.of(_scope.session).allowed)
        _discountAction(o, limited: limited, canEdit: canEdit),
      // P6-43: the store's promo code (the vouchers module, online)
      if (o != null &&
          _scope.session.hasModule(PosModule.vouchers) &&
          promoCodeOf(o) == null)
        _BarAction(
          id: 'promo',
          label: 'Promo-kod',
          icon: Icons.confirmation_number_outlined,
          reason: limited ? PosVoucherRepository.offlineMessage : null,
          onPressed: canEdit ? _promo : null,
        ),
    ];
    final Widget channel = SegmentedButton<PosChannel>(
      segments: const <ButtonSegment<PosChannel>>[
        ButtonSegment<PosChannel>(
          value: PosChannel.takeaway,
          label: Text('Olib ketish'),
          icon: Icon(Icons.shopping_bag_outlined),
        ),
        ButtonSegment<PosChannel>(
          value: PosChannel.hall,
          label: Text('Zalda, stolsiz'),
          icon: Icon(Icons.restaurant_outlined),
        ),
      ],
      selected: <PosChannel>{ctl.channel},
      onSelectionChanged: (Set<PosChannel> s) =>
          unawaited(ctl.setDraftChannel(s.first)),
    );
    return AppBar(
      titleSpacing: narrow ? 0 : null,
      title: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(title, style: RzType.title.copyWith(color: c.fg)),
          if (facts.isNotEmpty)
            Text(
              facts.join(' · '),
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
        ],
      ),
      bottom: narrow && ctl.isDraftOrder
          ? PreferredSize(
              preferredSize: const Size.fromHeight(56),
              child: Padding(
                padding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
                child: SizedBox(width: double.infinity, child: channel),
              ),
            )
          : null,
      actions: <Widget>[
        if (ctl.isDraftOrder && !narrow)
          Padding(padding: const EdgeInsets.only(right: 8), child: channel),
        if (hall && (o != null || ctl.isDraftOrder))
          TextButton.icon(
            onPressed: ctl.isDraftOrder || canChange ? _guests : null,
            icon: const Icon(Icons.people_outline),
            label: Text(
              '${o?.guestsCount ?? ctl.draftGuests} mehmon',
              style: RzType.headline,
            ),
          ),
        if (!narrow)
          for (final _BarAction a in bar)
            Tooltip(
              message: a.reason ?? a.label,
              child: TextButton.icon(
                key: ValueKey<String>('order-${a.id}'),
                onPressed: a.onPressed,
                icon: Icon(a.icon),
                label: Text(a.label),
              ),
            ),
        if (o != null)
          PopupMenuButton<String>(
            key: const ValueKey<String>('order-more'),
            tooltip: "Boshqa amallar",
            onSelected: (String v) {
              switch (v) {
                case 'refresh':
                  unawaited(ctl.refresh());
                case 'cancel':
                  unawaited(_cancelOrder());
                default:
                  for (final _BarAction a in bar) {
                    if (a.id == v) a.onPressed?.call();
                  }
              }
            },
            itemBuilder: (BuildContext context) => <PopupMenuEntry<String>>[
              if (narrow)
                for (final _BarAction a in bar)
                  PopupMenuItem<String>(
                    key: ValueKey<String>('order-${a.id}'),
                    value: a.id,
                    enabled: a.onPressed != null,
                    child: ListTile(
                      leading: Icon(a.icon),
                      title: Text(a.label),
                      subtitle: a.reason == null ? null : Text(a.reason!),
                    ),
                  ),
              const PopupMenuItem<String>(
                value: 'refresh',
                child: ListTile(
                  leading: Icon(Icons.refresh),
                  title: Text('Yangilash'),
                ),
              ),
              if (narrow) const PopupMenuDivider(),
              PopupMenuItem<String>(
                value: 'cancel',
                enabled: canChange,
                child: ListTile(
                  leading: const Icon(Icons.cancel_outlined),
                  title: const Text('Buyurtmani bekor qilish'),
                  subtitle: limited ? const Text(offlineOnlyReason) : null,
                ),
              ),
            ],
          ),
        if (!narrow) const SizedBox(width: 8),
      ],
    );
  }

  /// M5 S2: offline the button works when the server takes offline discounts and the order allows one.
  _BarAction _discountAction(
    PosOrder o, {
    required bool limited,
    required bool canEdit,
  }) {
    final mode = discountOfflineMode(
      limited: limited,
      offline: _scope.data.offline,
      orderUuid: o.uuid,
    );
    return _BarAction(
      id: 'discount',
      label: 'Chegirma',
      icon: Icons.percent_rounded,
      reason: mode.reason,
      onPressed: canEdit && mode.allowed ? _discount : null,
    );
  }

  Widget _body(OrderController ctl) {
    final PosException? error = ctl.loadError;
    if (error != null && ctl.catalog == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: InlineError(
            message: posErrorText(error),
            onRetry: () => unawaited(ctl.load()),
          ),
        ),
      );
    }
    final PosCatalog? cat = ctl.catalog;
    if (cat == null || (ctl.uuid != null && ctl.order == null)) {
      return const Center(child: CircularProgressIndicator());
    }
    final PosOrder? o = ctl.order;
    final bool open = ctl.isOpen;
    // P6-11: choy-non buttons only where the format has them (`guest_items`)
    final List<PosQuickItem> quickItems = quickItemsFor(_scope.session);
    final bool guestItems = _scope.session.hasModule(PosModule.guestItems);
    final Widget menu = MenuPanel(
      searchFocus: _searchFocus,
      catalog: cat,
      enabled: open && !ctl.busy,
      frequent: FrequentItems.of(_scope.data).top(
        cat,
        fallback: <int>[
          for (final PosOrderItem i in o?.items ?? const <PosOrderItem>[])
            for (final PosProduct p in cat.products)
              if (p.variants.any((PosVariant v) => v.id == i.productVariantId))
                p.id,
        ],
      ),
      onTap: (PosProduct p) => unawaited(_onProductTap(p)),
      onLongPress: (PosProduct p) => unawaited(_onProductLongPress(p)),
      onQuickPick: (PosProduct p, PosModifier m) =>
          unawaited(_onQuickSize(p, m)),
    );
    final Widget panel = OrderPanel(
      controller: ctl,
      // P3-26: bootstrap'dagi tez tugmalar (menyudagi belgi va choy-non); ro'yxat bo'sh bo'lsa nom bo'yicha
      quickProducts: quickProducts(
        cat,
        quickItems,
        hallId: o?.hall?.id,
        limit: 4,
        fallback: guestItems ? null : (PosProduct _) => false,
      ),
      onQuickAdd: (PosProduct p) {
        final PosVariant? v = quickVariantOf(p, quickItems);
        if (v != null && cat.isVariantAvailable(v)) {
          ctl.addLine(p, v, v.minimum);
        }
      },
      onItemTap: (PosOrderItem i) => unawaited(_onItemTap(i)),
      onDraftTap: (DraftLine l) => unawaited(_onDraftTap(l)),
      onSubmit: (bool send) => unawaited(_submit(send)),
      onSendHeld: () => unawaited(_sendHeld()),
      onBill: () => unawaited(_bill()),
      onSettlement: widget.banquetEvent == null
          ? null
          : () => unawaited(_settlement()),
      onCharge: (PosChargeKind k, bool waived) =>
          unawaited(_onCharge(k, waived)),
      onRemoveDiscount:
          (DiscountRules.of(_scope.session).allowed ||
                  promoCodeOf(ctl.order) != null) &&
              (!limitedMode(context) ||
                  (ctl.order != null &&
                      promoCodeOf(ctl.order) == null &&
                      discountOfflineMode(
                        limited: true,
                        offline: _scope.data.offline,
                        orderUuid: ctl.order!.uuid,
                      ).allowed))
          ? () => unawaited(_removeDiscount())
          : null,
      // P6-21: a course order always fires its courses (the module only gates new course numbers)
      onSendCourse: (int n) => unawaited(ctl.sendCourse(n, approve: _approve)),
      onPackaging: (PosPackagingLine l) => unawaited(_onPackaging(l)),
      // P6-34: a takeaway order not in the kitchen yet can be given (or changed to) a pickup time
      onPickup:
          o != null &&
              o.isOpen &&
              o.posChannel == PosChannel.takeaway &&
              (o.tableLabel ?? '').trim().isEmpty &&
              (o.pickup?.waiting ??
                  !o.items.any((PosOrderItem i) => i.wasSent)) &&
              _scope.session.hasModule(PosModule.scheduledPickup) &&
              !(_scope.data.offline?.active ?? false)
          ? () => unawaited(_onPickup())
          : null,
    );
    final RzColors c = context.rz;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        KitchenPrintBanner(issues: ctl.tickets.issues),
        if (o != null && !o.isOpen)
          MaterialBanner(
            backgroundColor: Color.alphaBlend(c.dangerSoft, c.surface),
            content: Text(
              o.status == 'canceled'
                  ? 'Buyurtma bekor qilingan.'
                  : 'Buyurtma yopilgan.',
            ),
            actions: <Widget>[
              TextButton(
                onPressed: () => Navigator.of(context).maybePop(),
                child: const Text('Zalga qaytish'),
              ),
            ],
          ),
        if (o != null && o.billLocked && o.isOpen)
          MaterialBanner(
            backgroundColor: Color.alphaBlend(c.brandSoft, c.surface),
            content: const Text(
              "Schyot chiqarilgan: o'chirish, chegirma va xizmat qatorini olib tashlash menejer tasdig'i bilan.",
            ),
            actions: const <Widget>[SizedBox.shrink()],
          ),
        Expanded(
          child: LayoutBuilder(
            builder: (BuildContext context, BoxConstraints box) {
              if (box.maxWidth >= 900) {
                return Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    Expanded(child: menu),
                    VerticalDivider(width: 1, color: c.line),
                    SizedBox(
                      width: box.maxWidth >= 1200 ? 460 : 400,
                      child: panel,
                    ),
                  ],
                );
              }
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  Padding(
                    padding: const EdgeInsets.all(8),
                    child: SegmentedButton<bool>(
                      segments: <ButtonSegment<bool>>[
                        const ButtonSegment<bool>(
                          value: true,
                          label: Text('Menyu'),
                          icon: Icon(Icons.restaurant_menu),
                        ),
                        ButtonSegment<bool>(
                          value: false,
                          label: Text('Buyurtma (${ctl.draft.length})'),
                          icon: const Icon(Icons.receipt_long_outlined),
                        ),
                      ],
                      selected: <bool>{_showMenu},
                      onSelectionChanged: (Set<bool> s) =>
                          setState(() => _showMenu = s.first),
                    ),
                  ),
                  Expanded(child: _showMenu ? menu : panel),
                ],
              );
            },
          ),
        ),
      ],
    );
  }
}

/// An action of the order's top bar: a button beside the name, or (on a narrow screen) a line of the "⋮" menu.
class _BarAction {
  const _BarAction({
    required this.id,
    required this.label,
    required this.icon,
    required this.reason,
    required this.onPressed,
  });

  final String id;
  final String label;
  final IconData icon;

  /// Why it does not work now ("Internet kerak ...").
  final String? reason;
  final VoidCallback? onPressed;
}
