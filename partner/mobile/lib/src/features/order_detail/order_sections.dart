import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../orders/order_widgets.dart';
import '../orders/order_words.dart';

/// A distance as the web panel words it, at most one decimal: "4,6 km", "4,6 км", "4.6 km".
String _kmWord(AppL10n tr, double km) {
  final String n = km.toStringAsFixed(1).replaceFirst('.0', '');
  return tr.t('orderDetail.km', <String, Object?>{
    'km': tr.language == AppLanguage.en ? n : n.replaceFirst('.', ','),
  });
}

/// Everything known of an order, for reading. Nothing here changes it.
class OrderSections extends StatelessWidget {
  const OrderSections({
    super.key,
    required this.order,
    required this.data,
    required this.open,
  });

  final PartnerOrder order;
  final PartnerData data;
  final OpenLink open;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerOrder o = order;
    final OrderCustomer? customer = o.customer;
    final OrderDelivery? delivery = o.delivery;
    final OrderCourier? courier = o.courier;
    final OrderDetail? detail = o.detail;
    final bool severalBranches =
        (data.session.bootstrap?.branches.length ?? 0) > 1;
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    final TextStyle plain = RzType.body.copyWith(color: c.fg);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: <Widget>[
        _Card(
          children: <Widget>[
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: <Widget>[
                OrderStatusChip(order: o, maxLines: 2),
                WaitChip(order: o, clock: data.clock),
              ],
            ),
            Text(
              <String>[
                typeWord(tr, o),
                if (severalBranches && o.branchName != null) o.branchName!,
              ].join(' · '),
              style: RzType.headline.copyWith(color: c.fg),
            ),
            if (laterPickupWords(tr, o, data.clock.now())
                case final List<String> later when later.isNotEmpty)
              Text(
                later.join('\n'),
                key: const Key('detail-pickup-later'),
                style: RzType.body.copyWith(
                  color: c.infoSoftFg,
                  fontWeight: FontWeight.w700,
                ),
              ),
            Text(
              tr.t('orders.at', <String, Object?>{
                'time': momentWord(o.createdAt, data.clock.now()),
              }),
              style: muted,
            ),
            if (detail?.acceptedBy case final PersonRef by)
              Text(
                tr.t('orderDetail.acceptedBy', <String, Object?>{
                  'name': by.name,
                }),
                key: const Key('detail-accepted-by'),
                style: muted,
              ),
            if (o.cancelReason != null)
              Text(
                <String>[
                  tr.t('orderDetail.cancelReason', <String, Object?>{
                    'reason': cancelReasonWord(tr, o.cancelReason!),
                  }),
                  if (o.cancelNote != null) o.cancelNote!,
                ].join('\n'),
                style: RzType.body.copyWith(color: c.danger),
              ),
          ],
        ),
        if (o.notes case final String notes when notes.trim().isNotEmpty)
          OrderNotice(
            tone: NoticeTone.warning,
            text: tr.t('orderDetail.note', <String, Object?>{'text': notes}),
          ),
        _Card(
          title: tr.t('orderDetail.items'),
          children: <Widget>[
            for (final OrderLine line in o.lines) _Line(line: line),
          ],
        ),
        if (customer != null && (customer.name ?? customer.phone) != null)
          _Card(
            title: tr.t('orderDetail.customer'),
            children: <Widget>[
              PhoneRow(
                callKey: const Key('detail-call'),
                name: customer.name ?? tr.t('orderDetail.customer.noName'),
                phone: customer.phone,
                open: open,
              ),
            ],
          ),
        if (delivery != null || courier != null)
          _Card(
            title: tr.t('orderDetail.delivery'),
            children: <Widget>[
              if (delivery?.address case final String address)
                Text.rich(
                  TextSpan(
                    text: address,
                    children: <InlineSpan>[
                      // By the kilometre: the fee was counted from the pin, which may stand nearer than the address says
                      if (delivery?.distanceKm case final double km)
                        TextSpan(
                          text: ' ·\u00a0${_kmWord(tr, km)}',
                          style: TextStyle(color: c.fgMuted),
                        ),
                    ],
                  ),
                  key: const Key('detail-address'),
                  style: plain,
                ),
              if (delivery?.zoneName case final String zone)
                Text(
                  tr.t('orderDetail.zone', <String, Object?>{'name': zone}),
                  style: muted,
                ),
              if (o.fleet case final OrderFleet fleet)
                if (fleet.name case final String name)
                  PhoneRow(
                    callKey: const Key('detail-call-courier'),
                    name: tr.t('orderDetail.fleet.named', <String, Object?>{
                      'name': name,
                    }),
                    phone: fleet.phone,
                    open: open,
                  )
                else
                  Text(
                    switch (fleet.state) {
                      'searching' => tr.t('orderDetail.fleet.searching'),
                      'found' => tr.t('orderDetail.fleet.found'),
                      'yours' => tr.t('orderDetail.fleet.yours'),
                      _ => fleet.text,
                    },
                    key: const Key('detail-fleet'),
                    style: fleet.state == 'yours'
                        ? RzType.body.copyWith(
                            color: c.warningSoftFg,
                            fontWeight: FontWeight.w700,
                          )
                        : plain,
                  )
              else if (courier != null)
                PhoneRow(
                  callKey: const Key('detail-call-courier'),
                  name: tr.t('orderDetail.courier', <String, Object?>{
                    'name': courier.name,
                  }),
                  phone: courier.phone,
                  open: open,
                )
              else
                Text(tr.t('orderDetail.noCourier'), style: muted),
            ],
          ),
        _Card(
          title: tr.t('orderDetail.payment'),
          children: <Widget>[
            Text(
              '${paymentMethodWord(tr, o)} · ${paymentStatusWord(tr, o)}',
              key: const Key('detail-payment'),
              style: RzType.headline.copyWith(
                color: o.isPaid ? c.success : c.fg,
              ),
            ),
            if (o.tillUnpaid)
              OrderNotice(
                key: const Key('detail-till-unpaid'),
                tone: NoticeTone.warning,
                text: tr.t('orderDetail.tillUnpaid'),
              ),
            if (detail?.tillRefundDue case final String due)
              OrderNotice(
                key: const Key('detail-refund-till'),
                tone: isSomeMoney(due)
                    ? NoticeTone.warning
                    : NoticeTone.success,
                text: isSomeMoney(due)
                    ? tr.t('orderDetail.refund.till', <String, Object?>{
                        'sum': moneyWord(tr, due),
                      })
                    : tr.t('orderDetail.refund.done'),
              )
            else if (detail?.refundBy == 'store_own_account' ||
                detail?.refundBy == 'store_cash')
              OrderNotice(
                key: const Key('detail-refund'),
                tone: detail!.refundReturned == true
                    ? NoticeTone.success
                    : NoticeTone.warning,
                text: tr.t(
                  detail.refundReturned == true
                      ? 'orderDetail.refund.done'
                      : detail.refundBy == 'store_cash'
                      ? 'orderDetail.refund.cash'
                      : 'orderDetail.refund.byStore',
                ),
              ),
            _Sum(tr.t('orderDetail.subtotal'), moneyWord(tr, o.subtotal)),
            if (isSomeMoney(o.discount))
              _Sum(
                tr.t('orderDetail.discount'),
                '−${moneyWord(tr, o.discount)}',
              ),
            if (isSomeMoney(o.deliveryPrice))
              _Sum(
                tr.t('orderDetail.deliveryPrice'),
                moneyWord(tr, o.deliveryPrice),
              ),
            if (isSomeMoney(o.serviceCharge))
              _Sum(
                tr.t('orderDetail.serviceCharge'),
                moneyWord(tr, o.serviceCharge),
              ),
            if (isSomeMoney(o.placeFee))
              _Sum(tr.t('orderDetail.placeFee'), moneyWord(tr, o.placeFee)),
            if (isSomeMoney(o.packaging))
              _Sum(tr.t('orderDetail.packaging'), moneyWord(tr, o.packaging)),
            Divider(height: 1, color: c.line),
            _Sum(
              tr.t('orderDetail.total'),
              moneyWord(tr, o.total),
              strong: true,
            ),
            // The store cannot give the money of a finished order back; saying so beats a missing button
            if (o.statusCode == 'delivered' && o.isPaid)
              Text(tr.t('orderDetail.refund.support'), style: muted),
          ],
        ),
        if (detail != null && detail.history.isNotEmpty)
          _Card(
            title: tr.t('orderDetail.history'),
            children: <Widget>[
              for (final OrderMove move in detail.history)
                _Sum(
                  statusWord(tr, move.status, type: o.type),
                  momentWord(move.at, data.clock.now()),
                ),
            ],
          ),
      ],
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(RzRadius.card),
        border: Border.all(color: c.line),
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: <Widget>[
            if (title != null)
              Semantics(
                header: true,
                child: Text(
                  title!,
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ),
            ...children,
          ],
        ),
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.line});

  final OrderLine line;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final TextDecoration? struck = line.voided
        ? TextDecoration.lineThrough
        : null;
    final String extras = <String>[
      ?line.variantName,
      for (final OrderModifier m in line.modifiers)
        m.quantity > 1 ? '${m.name} ×${m.quantity}' : m.name,
    ].join(', ');
    final Widget? price = line.totalPrice == null
        ? null
        : Text(
            moneyWord(tr, line.totalPrice),
            style: RzType.body.copyWith(color: c.fg, decoration: struck),
          );
    // Next to a large price there is no room left for the name
    final bool below = isTight(context);
    return MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  lineWord(line),
                  style: RzType.headline.copyWith(
                    color: line.voided ? c.fgMuted : c.fg,
                    decoration: struck,
                  ),
                ),
                if (extras.isNotEmpty)
                  Text(
                    extras,
                    style: RzType.body.copyWith(
                      color: c.fgMuted,
                      decoration: struck,
                    ),
                  ),
                if (line.voided)
                  Text(
                    tr.t('orderDetail.voided'),
                    style: RzType.footnote.copyWith(color: c.danger),
                  )
                else if (line.kitchenStatus == 'ready')
                  Text(
                    tr.t('orderDetail.lineReady'),
                    style: RzType.footnote.copyWith(color: c.success),
                  ),
                if (below) ?price,
              ],
            ),
          ),
          if (!below && price != null) ...<Widget>[
            const SizedBox(width: 12),
            price,
          ],
        ],
      ),
    );
  }
}

class _Sum extends StatelessWidget {
  const _Sum(this.label, this.value, {this.strong = false});

  final String label;
  final String value;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final TextStyle style = (strong ? RzType.title : RzType.body).copyWith(
      color: context.rz.fg,
    );
    return MergeSemantics(
      // A sum is never cut: with large text it goes under its name
      child: SizedBox(
        width: double.infinity,
        child: Wrap(
          alignment: WrapAlignment.spaceBetween,
          spacing: 12,
          children: <Widget>[
            Text(label, style: style),
            // One wider than the screen is drawn smaller, never broken
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(value, style: style),
            ),
          ],
        ),
      ),
    );
  }
}
