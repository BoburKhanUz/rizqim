import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../counter/counter_format.dart';
import '../../menu_day/menu_day.dart';
import '../../shell/pos_scope.dart';
import 'discount_dialog.dart';
import 'order_controller.dart';
import 'order_draft.dart';
import 'order_format.dart';
import 'quick_modifiers.dart';
import 'restaurant_widgets.dart';
import 'takeaway_widgets.dart';

/// Buyurtmaning o'ng paneli: bosqichlar (raqami, vaqti, kim qo'shgani, qatorlar holati bilan), yangi bosqich
/// qoralamasi, choy-non tez tugmalari, jami (xizmat qatorlari bilan) va amallar.
class OrderPanel extends StatefulWidget {
  const OrderPanel({
    super.key,
    required this.controller,
    required this.quickProducts,
    required this.onQuickAdd,
    required this.onItemTap,
    required this.onDraftTap,
    required this.onSubmit,
    required this.onSendHeld,
    required this.onBill,
    required this.onCharge,
    this.onRemoveDiscount,
    this.onSendCourse,
    this.onPackaging,
    this.onPickup,
    this.onSettlement,
  });

  final OrderController controller;

  /// Choy-non tez tugmalari.
  final List<PosProduct> quickProducts;
  final ValueChanged<PosProduct> onQuickAdd;
  final ValueChanged<PosOrderItem> onItemTap;
  final ValueChanged<DraftLine> onDraftTap;

  /// `true` — "Yuborish", `false` — "Saqlash".
  final ValueChanged<bool> onSubmit;
  final VoidCallback onSendHeld;
  final VoidCallback onBill;

  /// Xizmat qatorini olib tashlash yoki qaytarish.
  final void Function(PosChargeKind kind, bool waived) onCharge;

  /// P3-37: chegirmani olib tashlash (`null` — amal yo'q: internetsiz yoki ruxsat yo'q).
  final VoidCallback? onRemoveDiscount;

  /// P6-21: "N-kursni yuborish" (`null` — kurslar paneli yo'q).
  final ValueChanged<int>? onSendCourse;

  /// P6-34: qadoq qatorini olib tashlash (yoki olib tashlanganini qaytarish).
  final ValueChanged<PosPackagingLine>? onPackaging;

  /// P6-34: "Vaqtga" (olib ketish vaqti); `null` — tugma yo'q.
  final VoidCallback? onPickup;

  /// P6-54 (C1): a banquet event's day order: no "Schyot" — it is paid only through the event's final settlement
  /// ("Yakuniy hisob"); `null` — an ordinary order.
  final VoidCallback? onSettlement;

  @override
  State<OrderPanel> createState() => _OrderPanelState();
}

class _OrderPanelState extends State<OrderPanel> {
  final ScrollController _scroll = ScrollController();
  final GlobalKey _charges = GlobalKey();
  int _lastCount = -1;

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  void _scrollToEnd(int count) {
    if (count == _lastCount) return;
    _lastCount = count;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.jumpTo(_scroll.position.maxScrollExtent);
        // To the last dish: the charges below it (a low screen) stay a scroll away. Measured at the end, where the
        // list has built them
        WidgetsBinding.instance.addPostFrameCallback((_) {
          final double below = _charges.currentContext?.size?.height ?? 0;
          if (below <= 0 || !_scroll.hasClients) return;
          final double at = _scroll.position.maxScrollExtent - below;
          _scroll.jumpTo(at < 0 ? 0 : at);
        });
        WidgetsBinding.instance.ensureVisualUpdate();
      }
    });
  }

  void _showCharges() {
    if (!_scroll.hasClients) return;
    unawaited(
      _scroll.animateTo(
        _scroll.position.maxScrollExtent,
        duration: const Duration(milliseconds: 200),
        curve: Curves.easeOut,
      ),
    );
  }

  /// A cheap till (1024x600): with every charge pinned the dishes would get about 100 px of it.
  static const double _lowHeight = 620;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) =>
        _panel(context, low: box.maxHeight < _lowHeight),
  );

  Widget _panel(BuildContext context, {required bool low}) {
    final RzColors c = context.rz;
    final OrderController ctl = widget.controller;
    final PosOrder? order = ctl.order;
    final bool open = ctl.isOpen;
    final List<DraftLine> draft = ctl.draft;
    final Map<int, List<PosOrderItem>> rounds =
        order?.itemsByRound ?? const <int, List<PosOrderItem>>{};
    final List<int> roundNos = rounds.keys.toList()..sort();
    _scrollToEnd((order?.items.length ?? 0) * 1000 + draft.length);

    Widget totals(_TotalsPart part) => _Totals(
      controller: ctl,
      part: part,
      onCharge: widget.onCharge,
      onRemoveDiscount: widget.onRemoveDiscount,
      onPackaging: widget.onPackaging,
      onPickup: widget.onPickup,
      onShowLines: _showCharges,
    );

    final List<Widget> children = <Widget>[
      for (final int n in roundNos)
        _RoundSection(round: n, items: rounds[n]!, onItemTap: widget.onItemTap),
      if (open && draft.isNotEmpty)
        _DraftSection(
          controller: ctl,
          round: (order?.rounds ?? 0) + 1,
          onTap: widget.onDraftTap,
        ),
      if (roundNos.isEmpty && draft.isEmpty)
        const Padding(
          padding: EdgeInsets.only(top: 48),
          child: EmptyState(
            icon: Icons.restaurant_menu_outlined,
            title: "Hali taom yo'q",
            message: 'Menyudan taom tanlang: u shu yerda chiqadi.',
          ),
        ),
      if (low && order != null)
        Padding(
          key: _charges,
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: totals(_TotalsPart.lines),
        ),
    ];

    final List<PosOrderItem> held = ctl.held;
    final int unsent = ctl.unsentNow.length;
    final bool canSend = open && (draft.isNotEmpty || unsent > 0);
    final String sendLabel = draft.isNotEmpty
        ? (ctl.holdRound ? 'Saqlash (ushlab)' : 'Yuborish (${draft.length})')
        : (unsent > 0 ? 'Yuborish ($unsent)' : 'Yuborish');

    return ColoredBox(
      color: c.surface,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (open && widget.quickProducts.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
              child: Row(
                children: <Widget>[
                  Text(
                    'Choy-non:',
                    style: RzType.footnote.copyWith(color: c.fgMuted),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      children: <Widget>[
                        for (final PosProduct p in widget.quickProducts)
                          ActionChip(
                            key: ValueKey<String>('quick-${p.id}'),
                            avatar: const Icon(Icons.add, size: 18),
                            label: Text(p.name),
                            labelStyle: RzType.headline,
                            materialTapTargetSize: MaterialTapTargetSize.padded,
                            onPressed: ctl.busy
                                ? null
                                : () => widget.onQuickAdd(p),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          Divider(height: 1, color: c.line),
          Expanded(
            child: ListView(
              controller: _scroll,
              padding: const EdgeInsets.only(bottom: 12),
              children: children,
            ),
          ),
          // P6-21: the order's courses and the next one to fire
          if (open &&
              widget.onSendCourse != null &&
              (order?.courses.isNotEmpty ?? false))
            CourseBar(
              courses: order!.courses,
              enabled: !ctl.busy,
              onSend: widget.onSendCourse!,
            ),
          if (open && held.isNotEmpty)
            Material(
              color: Color.alphaBlend(c.warningSoft, c.surface),
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 8, 4),
                child: Row(
                  children: <Widget>[
                    Icon(Icons.pause_circle_outline, color: c.warningSoftFg),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Ushlab turilgan: ${held.length} ta taom',
                        style: RzType.body.copyWith(color: c.fg),
                      ),
                    ),
                    Tooltip(
                      message: 'Hozir yuborish (F5)',
                      child: TextButton.icon(
                        onPressed: ctl.busy ? null : widget.onSendHeld,
                        icon: const Icon(Icons.send_outlined),
                        label: const Text('Hozir yuborish'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          Divider(height: 1, color: c.line),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: totals(low ? _TotalsPart.total : _TotalsPart.all),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 4, 12, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                if (open && draft.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Row(
                      children: <Widget>[
                        Text(
                          'Oshxonaga:',
                          style: RzType.footnote.copyWith(color: c.fgMuted),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: SegmentedButton<bool>(
                            showSelectedIcon: false,
                            segments: const <ButtonSegment<bool>>[
                              ButtonSegment<bool>(
                                value: false,
                                label: Text('Hozir'),
                                icon: Icon(Icons.send_outlined),
                              ),
                              ButtonSegment<bool>(
                                value: true,
                                label: Text('Ushlab turish'),
                                icon: Icon(Icons.pause_circle_outline),
                              ),
                            ],
                            selected: <bool>{ctl.holdRound},
                            onSelectionChanged: (Set<bool> s) =>
                                ctl.setHoldRound(s.first),
                          ),
                        ),
                      ],
                    ),
                  ),
                Row(
                  children: <Widget>[
                    Expanded(
                      child: RzButton(
                        label: 'Saqlash',
                        size: RzButtonSize.lg,
                        variant: RzButtonVariant.secondary,
                        onPressed: open && draft.isNotEmpty && !ctl.busy
                            ? () => widget.onSubmit(false)
                            : null,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      flex: 2,
                      child: RzButton(
                        key: const ValueKey<String>('send'),
                        label: sendLabel,
                        icon: Icons.send,
                        size: RzButtonSize.lg,
                        loading: ctl.submitting,
                        onPressed: canSend ? () => widget.onSubmit(true) : null,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                if (widget.onSettlement != null) ...<Widget>[
                  Text(
                    "Yakuniy hisob orqali to'lanadi",
                    key: const ValueKey<String>('order-banquet-note'),
                    textAlign: TextAlign.center,
                    style: RzType.footnote.copyWith(color: c.fgMuted),
                  ),
                  const SizedBox(height: 4),
                  Tooltip(
                    message: 'Yakuniy hisob (F8)',
                    child: RzButton(
                      key: const ValueKey<String>('order-banquet-settlement'),
                      label: 'Yakuniy hisob',
                      icon: Icons.receipt_long_outlined,
                      size: RzButtonSize.lg,
                      variant: RzButtonVariant.success,
                      fullWidth: true,
                      onPressed: order != null && !ctl.busy
                          ? widget.onSettlement
                          : null,
                    ),
                  ),
                ] else
                  // P6-25: no bill while a dish waits for its weight (the server refuses it: weight_pending)
                  Tooltip(
                    message: 'Schyot (F8)',
                    child: RzButton(
                      key: const ValueKey<String>('order-bill'),
                      label: (order?.weightPending ?? 0) > 0
                          ? weightPendingLabel(order!.weightPending)
                          : 'Schyot',
                      icon: (order?.weightPending ?? 0) > 0
                          ? Icons.scale_outlined
                          : Icons.receipt_long_outlined,
                      size: RzButtonSize.lg,
                      variant: RzButtonVariant.success,
                      fullWidth: true,
                      onPressed:
                          order != null &&
                              !ctl.busy &&
                              (order.weightPending == 0 || !order.isOpen)
                          ? widget.onBill
                          : null,
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _RoundSection extends StatelessWidget {
  const _RoundSection({
    required this.round,
    required this.items,
    required this.onItemTap,
  });

  final int round;
  final List<PosOrderItem> items;
  final ValueChanged<PosOrderItem> onItemTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final DateTime? at = items
        .map((PosOrderItem i) => i.addedAt)
        .whereType<DateTime>()
        .fold<DateTime?>(
          null,
          (DateTime? a, DateTime b) => a == null || b.isBefore(a) ? b : a,
        );
    final String? who = items
        .map((PosOrderItem i) => i.addedBy?.name)
        .whereType<String>()
        .firstOrNull;
    final PosMoney sum = PosMoney.sum(
      items
          // (a flagged pre-order line is not money: the server counts it 0)
          .where((PosOrderItem i) => !i.isVoid && !i.notCounted)
          .map((PosOrderItem i) => i.totalPrice),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Container(
          color: Color.alphaBlend(c.surface2, c.surface),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          child: Row(
            children: <Widget>[
              Text(
                round == 0 ? 'Boshqa taomlar' : '$round-yuborish',
                style: RzType.headline.copyWith(color: c.fg),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  <String>[
                    if (at != null) formatReceiptTime(at.toStoreTime()),
                    ?who,
                  ].join(' · '),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ),
              Text(sum.format(), style: RzType.footnote.copyWith(color: c.fg)),
            ],
          ),
        ),
        for (final PosOrderItem i in items) ...<Widget>[
          PosOrderLineTile(
            key: ValueKey<String>('item-${i.id}'),
            quantityLabel: itemQuantityLabel(i),
            name: i.displayName,
            // P6-31: a combo's parts, without prices
            parts: i.isCombo
                ? comboPartLines(i.comboParts)
                : setPartLines(i.setParts),
            modifiers: itemModifierLabels(i),
            note: i.note,
            seat: i.seatNo,
            amount: i.notCounted ? null : i.totalPrice,
            voided: i.isVoid,
            voidReason: i.voidReason,
            status: restaurantStatusChip(i),
            onTap: () => onItemTap(i),
          ),
          if (i.movedFrom != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 12, 6),
              child: Text(
                "${i.movedFrom} dan ko'chirildi",
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
          // Wave X: a pre-ordered dish that cannot be cooked now (stop-list, removed from the menu): the kitchen
          // will not get it and it is not in the total (the server counts it 0 and voids it when the bill is
          // created, so a payment is never held up); the cashier may remove or replace it at once
          if (i.notCounted)
            Padding(
              key: ValueKey<String>('item-unavailable-${i.id}'),
              padding: const EdgeInsets.fromLTRB(16, 0, 12, 6),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Icon(Icons.block_rounded, size: 18, color: c.dangerSoftFg),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      "Yo'q edi, hisobga kirmaydi: ${i.unavailableReason} Oshxonaga yuborilmaydi; schyot "
                      "chiqarilganda o'zi olib tashlanadi. Xohlasangiz hozir olib tashlang yoki almashtiring.",
                      style: RzType.footnote.copyWith(color: c.dangerSoftFg),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ],
    );
  }
}

class _DraftSection extends StatelessWidget {
  const _DraftSection({
    required this.controller,
    required this.round,
    required this.onTap,
  });

  final OrderController controller;
  final int round;
  final ValueChanged<DraftLine> onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final OrderController ctl = controller;
    return Container(
      margin: const EdgeInsets.fromLTRB(8, 8, 8, 0),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(RzRadius.card),
        border: Border.all(color: c.brand, width: 1.5),
        color: Color.alphaBlend(c.brandSoft.withValues(alpha: 0.35), c.surface),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 8, 4),
            child: Text(
              'Yangi taomlar ($round-yuborish) · ${ctl.draftEstimate.format()}',
              style: RzType.headline.copyWith(color: c.brandSoftFg),
            ),
          ),
          for (final DraftLine l in ctl.draft) ...<Widget>[
            PosOrderLineTile(
              key: ValueKey<String>('draft-${l.key}'),
              quantityLabel: l.quantity.label(
                l.variant.unit,
                unitLabel: l.variant.unitLabel,
              ),
              name: l.name,
              // P6-31: a combo's picks; P6-32: quick groups are on the line's buttons below
              parts: l.combo != null
                  ? l.comboParts
                  : setPartLines(l.product.setParts),
              modifiers: l.combo != null || quickGroupsOf(l.product).isEmpty
                  ? l.modifierLabels
                  : l.dialogModifierLabels,
              note: l.note,
              seat: l.seatNo,
              amount: l.estimate,
              amountBelow: true,
              status: l.fireMode == PosFireMode.hold
                  ? const PosToneChip(
                      label: 'Ushlab turiladi',
                      tone: PosChipTone.warning,
                      icon: Icons.pause_circle_outline,
                    )
                  : (l.fireMode == PosFireMode.now && ctl.holdRound
                        ? const PosToneChip(
                            label: 'Hozir yuboriladi',
                            tone: PosChipTone.info,
                          )
                        : null),
              leading: l.variant.unit.isMeasured
                  ? null
                  : PosQuantityStepper(
                      value: l.quantity,
                      step: l.variant.step,
                      min: l.variant.minimum,
                      buttonSize: 48,
                      onChanged: (PosQuantity q) => ctl.setQuantity(l.key, q),
                      onRemove: () => ctl.removeLine(l.key),
                    ),
              trailing: l.variant.unit.isMeasured
                  ? IconButton(
                      tooltip: 'Olib tashlash',
                      onPressed: () => ctl.removeLine(l.key),
                      icon: const Icon(Icons.delete_outline),
                    )
                  : null,
              onTap: () => onTap(l),
            ),
            if (l.combo == null && quickGroupsOf(l.product).isNotEmpty)
              QuickModifierBar(
                product: l.product,
                selected: l.modifiers,
                availability: ctl.catalog?.availability,
                keyPrefix: 'draft-${l.key}-mod',
                onChanged: (Map<String, int> m) =>
                    ctl.setDraftModifiers(l.key, m),
              ),
          ],
          const SizedBox(height: 6),
        ],
      ),
    );
  }
}

/// What of the order's sums is drawn: all together, or (a low screen) the charge lines under the dishes and the total
/// pinned above the buttons.
enum _TotalsPart { all, lines, total }

class _Totals extends StatelessWidget {
  const _Totals({
    required this.controller,
    required this.part,
    required this.onShowLines,
    required this.onCharge,
    this.onRemoveDiscount,
    this.onPackaging,
    this.onPickup,
  });

  final OrderController controller;
  final _TotalsPart part;

  /// Scrolls to the charge lines ([_TotalsPart.total]).
  final VoidCallback onShowLines;
  final void Function(PosChargeKind kind, bool waived) onCharge;
  final VoidCallback? onRemoveDiscount;
  final ValueChanged<PosPackagingLine>? onPackaging;
  final VoidCallback? onPickup;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosOrder? o = controller.order;
    final PosMoney draft = controller.draftEstimate;
    if (o == null) {
      return PosTotalsPanel(
        lines: const <PosTotalsLine>[],
        totalLabel: 'Yangi taomlar (taxminan)',
        total: draft,
      );
    }
    final PosOrderCharges ch = o.charges;
    final bool open = o.isOpen;
    final bool packagingOffline =
        PosScope.maybeOf(context)?.data.offline?.active ?? false;
    final PosEntitlements plan =
        PosScope.maybeOf(context)?.session.entitlements ?? PosEntitlements.open;
    final PosFormat? format = PosScope.maybeOf(context)?.session.posFormat;
    final bool serviceChargeOn =
        format == null ||
        (format.has(PosModule.serviceCharge) && !format.serviceChargeZero);
    PosTotalsLine? charge(PosChargeKind kind, String label, PosMoney amount) {
      final bool waived = ch.waived.contains(kind);
      if (!waived && amount.isZero) return null;
      final PosChargeWaiver? w = ch.waivers
          .where((PosChargeWaiver x) => x.charge == kind.wire)
          .lastOrNull;
      // P4-21: taking a waived service charge back is the plan's service_charge; taking it off is always allowed
      // P6-11: nor where the format has no service charge (or the law keeps it at 0%, stolovaya)
      final bool restoreLocked =
          waived &&
          kind == PosChargeKind.serviceCharge &&
          (!plan.has(PosFeature.serviceCharge) || !serviceChargeOn);
      final String waivedText =
          'Olib tashlandi${w == null || w.reason.isEmpty ? '' : ': ${w.reason}'}';
      return PosTotalsLine(
        label: label,
        amount: amount,
        waived: waived,
        detail: restoreLocked
            ? '$waivedText · ${serviceChargeOn ? plan.lockLabel(PosFeature.serviceCharge) : 'formatda yo\'q'}'
            : waived
            ? waivedText
            : null,
        actionLabel: open && !restoreLocked
            ? (waived ? 'Qaytarish' : 'Olib tashlash')
            : null,
        onAction: open && !restoreLocked ? () => onCharge(kind, waived) : null,
      );
    }

    final List<PosTotalsLine> lines = <PosTotalsLine>[
      PosTotalsLine(
        label: 'Taomlar',
        amount: ch.itemsSubtotal.isZero ? o.subtotal : ch.itemsSubtotal,
      ),
      if (o.hasDiscount)
        PosTotalsLine(
          label: discountLabel(o),
          amount: o.discount,
          negative: true,
          // P6-43: a promo code says itself in the label
          detail: promoCodeOf(o) == null ? o.discountReason : null,
          actionLabel: open && onRemoveDiscount != null
              ? 'Olib tashlash'
              : null,
          onAction: open ? onRemoveDiscount : null,
        ),
      ?charge(PosChargeKind.roomFee, 'Xona puli', o.roomFeeAmount),
      ?charge(
        PosChargeKind.minSpendTopup,
        ch.minSpend.isZero
            ? "Minimal summaga qo'shimcha"
            : "Minimal summa (${ch.minSpend.format()}) gacha",
        o.minSpendTopupAmount,
      ),
      ?charge(
        PosChargeKind.serviceCharge,
        'Xizmat haqi ${formatPercent(ch.serviceChargePercent)}%',
        o.serviceChargeAmount,
      ),
      ?charge(
        PosChargeKind.placeFee,
        o.placeFeeIsCover ? 'Joy puli (hamma mehmon)' : 'Joy puli',
        o.placeFeeAmount,
      ),
      // P6-34: each packaging line, removable with a reason (online only)
      for (final PosPackagingLine l in o.packagingLines)
        PosTotalsLine(
          label: l.quantity > 1 ? '${l.name} × ${l.quantity}' : l.name,
          amount: l.removed ? l.unitPrice * l.quantity : l.amount,
          waived: l.removed,
          detail: l.removed
              ? 'Olib tashlandi${(l.removedReason ?? '').isEmpty ? '' : ': ${l.removedReason}'}'
              : (packagingOffline && open
                    ? "Internet yo'q: olib tashlab bo'lmaydi"
                    : null),
          actionLabel: open && onPackaging != null && !packagingOffline
              ? (l.removed ? 'Qaytarish' : 'Olib tashlash')
              : null,
          onAction: open && onPackaging != null && !packagingOffline
              ? () => onPackaging!(l)
              : null,
        ),
    ];
    final PosPickupTime? pickup = o.pickup;
    if (part == _TotalsPart.lines) {
      return PosTotalsPanel(lines: lines, total: null);
    }
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (onPickup != null || pickup != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Align(
              alignment: Alignment.centerLeft,
              child: PickupTimeButton(
                label: pickupTimeLabel(pickup),
                waiting: pickup?.waiting ?? true,
                onPressed: onPickup,
              ),
            ),
          ),
        if (part == _TotalsPart.all)
          PosTotalsPanel(lines: lines, total: o.totalPrice)
        else
          InkWell(
            key: const ValueKey<String>('order-charges'),
            onTap: onShowLines,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                PosTotalsPanel(
                  lines: const <PosTotalsLine>[],
                  total: o.totalPrice,
                ),
                if (lines.length > 1)
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          lines
                              .skip(1)
                              .map((PosTotalsLine l) => l.label)
                              .join(', '),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: RzType.footnote.copyWith(color: c.fgMuted),
                        ),
                      ),
                      Icon(
                        Icons.keyboard_arrow_down_rounded,
                        size: 18,
                        color: c.fgMuted,
                      ),
                    ],
                  ),
              ],
            ),
          ),
        // Review P6 wave 4 (C1): the server dropped the promo code (the items fell under its minimum)
        if (o.promoNote != null && o.promoNote!.trim().isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              o.promoNote!,
              key: const ValueKey<String>('order-promo-note'),
              style: RzType.footnote.copyWith(color: c.warningSoftFg),
            ),
          ),
        if (!draft.isZero)
          Text(
            '+ yangi taomlar ≈ ${draft.format()}',
            textAlign: TextAlign.right,
            style: RzType.footnote.copyWith(color: c.brandSoftFg),
          ),
      ],
    );
  }
}
