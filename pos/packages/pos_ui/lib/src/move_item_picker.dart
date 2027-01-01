import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'order_number.dart';
import 'quantity.dart';

/// Taom qayerga va qancha ko'chadi: ochiq hisob ([order]) yoki bo'sh stol ([table], yangi hisob ochiladi).
class MoveItemChoice {
  const MoveItemChoice({
    required this.place,
    this.order,
    this.table,
    this.quantity,
  });

  /// Ekranga: "Stol 7".
  final String place;
  final FloorOrder? order;
  final FloorTable? table;

  /// `null` — hammasi.
  final PosQuantity? quantity;
}

/// Review L (LH 7): bitta taomni boshqa stolga ko'chirish. Miqdor (bo'linadigan taomda) va joylar: ochiq hisoblar va bo'sh
/// stollar, zallar bo'yicha. Kassa oynasi va ofitsiant varag'i shu bittasini ko'rsatadi.
class MoveItemPicker extends StatefulWidget {
  const MoveItemPicker({
    super.key,
    required this.item,
    required this.orderUuid,
    required this.currentTableId,
    required this.loadFloor,
    required this.onPicked,
  });

  final PosOrderItem item;
  final String orderUuid;
  final int? currentTableId;
  final Future<PosFloor> Function() loadFloor;
  final ValueChanged<MoveItemChoice> onPicked;

  @override
  State<MoveItemPicker> createState() => _MoveItemPickerState();
}

class _MoveItemPickerState extends State<MoveItemPicker> {
  late Future<PosFloor> _floor = widget.loadFloor();
  late PosQuantity _quantity = widget.item.quantity;

  PosOrderItem get _item => widget.item;

  void _pick(String place, {FloorOrder? order, FloorTable? table}) =>
      widget.onPicked(
        MoveItemChoice(
          place: place,
          order: order,
          table: table,
          quantity: _quantity == _item.quantity ? null : _quantity,
        ),
      );

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (_item.divisible) ...<Widget>[
          Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  'Qancha: ${_quantity == _item.quantity ? 'hammasi' : "${_quantity.label(_item.unit)}, qolgani shu hisobda"}',
                  key: const ValueKey<String>('move-item-quantity'),
                  style: RzType.body.copyWith(color: c.fg),
                ),
              ),
              PosQuantityStepper(
                value: _quantity,
                unit: _item.unit,
                step: _step,
                min: _step,
                max: _item.quantity,
                onChanged: (PosQuantity q) => setState(() => _quantity = q),
              ),
            ],
          ),
          const SizedBox(height: 8),
        ],
        Expanded(
          child: FutureBuilder<PosFloor>(
            future: _floor,
            builder: (BuildContext context, AsyncSnapshot<PosFloor> s) {
              if (s.hasError) {
                return InlineError(
                  message: "Joylar ro'yxatini yuklab bo'lmadi.",
                  onRetry: () => setState(() => _floor = widget.loadFloor()),
                );
              }
              if (!s.hasData) {
                return const Center(child: CircularProgressIndicator());
              }
              final List<Widget> rows = _rows(context, s.data!);
              return rows.isEmpty
                  ? const EmptyState(
                      icon: Icons.table_restaurant_outlined,
                      title: "Boshqa stol yo'q",
                    )
                  : ListView(children: rows);
            },
          ),
        ),
      ],
    );
  }

  PosQuantity get _step =>
      _item.unit.isMeasured ? const PosQuantity.milli(100) : PosQuantity.one;

  List<Widget> _rows(BuildContext context, PosFloor floor) {
    final RzColors c = context.rz;
    Widget title(String text) => Padding(
      padding: const EdgeInsets.fromLTRB(4, 10, 4, 6),
      child: Text(text, style: RzType.headline.copyWith(color: c.fgMuted)),
    );
    final List<Widget> rows = <Widget>[];
    for (final FloorHall h in floor.halls) {
      final List<Widget> places = <Widget>[
        for (final FloorTable t in h.tables)
          if (h.isActive &&
              t.isActive &&
              t.status != FloorTableStatus.inactive) ...<Widget>[
            for (final FloorOrder o in t.orders)
              if (o.uuid != widget.orderUuid) _order(context, t.name, o),
            if (t.orders.isEmpty && t.id != widget.currentTableId)
              _Place(
                key: ValueKey<String>('move-to-table-${t.id}'),
                title: t.name,
                subtitle: t.reservation != null
                    ? "bo'sh, bron bor: yangi hisob ochiladi"
                    : "bo'sh: yangi hisob ochiladi",
                icon: Icons.add_circle_outline,
                onTap: () => _pick(t.name, table: t),
              ),
          ],
      ];
      if (places.isEmpty) continue;
      rows
        ..add(title(h.name))
        ..addAll(places);
    }
    final List<Widget> loose = <Widget>[
      for (final FloorOrder o in floor.untabledOrders)
        if (o.uuid != widget.orderUuid &&
            PosChannel.fromWire(o.channel) == PosChannel.hall)
          _order(context, 'Zalda, stolsiz', o),
    ];
    if (loose.isNotEmpty) {
      rows
        ..add(title('Stolsiz'))
        ..addAll(loose);
    }
    return rows;
  }

  Widget _order(BuildContext context, String place, FloorOrder o) => _Place(
    key: ValueKey<String>('move-to-order-${o.uuid}'),
    title: <String>[
      place,
      if (o.queueNumber case final int n) orderNumberLabel(n),
    ].join(' · '),
    subtitle: <String>[
      ?o.shortCode,
      o.totalPrice.format(),
      ?o.waiter?.name,
      if (o.billPrinted) "schyot chiqqan: menejer tasdig'i kerak",
    ].join(' · '),
    icon: Icons.receipt_long_outlined,
    onTap: () => _pick(place, order: o),
  );
}

class _Place extends StatelessWidget {
  const _Place({
    super.key,
    required this.title,
    required this.subtitle,
    required this.icon,
    required this.onTap,
  });

  final String title;
  final String subtitle;
  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Material(
        color: Color.alphaBlend(c.surface2, c.surface),
        borderRadius: BorderRadius.circular(RzRadius.control),
        child: InkWell(
          borderRadius: BorderRadius.circular(RzRadius.control),
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: RzTouch.large),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              child: Row(
                children: <Widget>[
                  Icon(icon, color: c.fg),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          title,
                          style: RzType.headline.copyWith(color: c.fg),
                        ),
                        Text(
                          subtitle,
                          style: RzType.footnote.copyWith(color: c.fgMuted),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// L review F5: hisobdagi oxirgi taom ko'chishidan oldin — hisob yopiladi, chegirmasi va olib tashlangan haqlari yangi
/// hisobga o'tmaydi. Kassa va ofitsiant ilovasi bir xil so'raydi (birlashtirishdagidek).
Future<bool> confirmMoveLoses(
  BuildContext context, {
  required PosOrderItem item,
  required MoveItemChoice to,
  required PosMergePreview lost,
}) async =>
    await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: const Text("Oxirgi taom ko'chirilsinmi?"),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                "${item.displayName} — ${to.place}. Bu hisob bo'shab yopiladi.",
              ),
              for (final String line in moveLosesLines(lost))
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: Text(line),
                ),
              if (lost.totalAfter case final PosMoney total)
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: Text(
                    '${to.place}, yangi jami: ${total.format()}',
                    key: const ValueKey<String>('move-loses-total'),
                    style: RzType.headline,
                  ),
                ),
            ],
          ),
        ),
        actions: <Widget>[
          RzButton(
            label: 'Bekor qilish',
            variant: RzButtonVariant.ghost,
            onPressed: () => Navigator.of(context).pop(false),
          ),
          RzButton(
            key: const ValueKey<String>('move-loses-yes'),
            label: "Baribir ko'chirish",
            variant: RzButtonVariant.danger,
            onPressed: () => Navigator.of(context).pop(true),
          ),
        ],
      ),
    ) ??
    false;

List<String> moveLosesLines(PosMergePreview p) {
  final String? reason = p.lostDiscountReason;
  return <String>[
    if (p.lostDiscount.isPositive)
      "Uning chegirmasi bekor bo'ladi: ${p.lostDiscount.format()}${reason == null ? '' : ' (${reason.startsWith('promo:') ? 'promo-kod ${reason.substring(6)}' : reason})'}.",
    for (final ({String label, PosMoney? amount}) w in p.lostWaivers)
      "Olib tashlangan ${w.label.toLowerCase()} yana hisoblanadi${w.amount == null ? '' : ': ${w.amount!.format()}'}.",
    if (p.totalBefore != null)
      'Hozir ikki hisob birga: ${p.totalBefore!.format()}.',
  ];
}
