import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/limited_mode.dart';
import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import 'cashier_ui.dart';

/// Review L (LH 4): eski chekni raqami bo'yicha topish. Kassa faqat bugungi buyurtmalarni biladi; mehmon kecha yoki
/// undan oldin olgan chek bilan qaytib kelsa, schyot serverdan topiladi va odatdagi schyot sahifasi ochiladi: chek
/// nusxasi va "Pulni qaytarish" o'sha yerda.
class OldReceiptPage extends StatefulWidget {
  const OldReceiptPage({super.key});

  @override
  State<OldReceiptPage> createState() => _OldReceiptPageState();
}

/// Sahifani ochadigan tugma (Smena bo'limi).
class OldReceiptButton extends StatelessWidget {
  const OldReceiptButton({super.key});

  @override
  Widget build(BuildContext context) => RzButton(
    key: const ValueKey<String>('old-receipt'),
    label: 'Eski chekni topish',
    icon: Icons.manage_search_rounded,
    size: RzButtonSize.lg,
    variant: RzButtonVariant.secondary,
    onPressed: () =>
        unawaited(CashierRoutes.push<void>(context, const OldReceiptPage())),
  );
}

class _OldReceiptPageState extends State<OldReceiptPage> {
  final TextEditingController _number = TextEditingController();
  List<PosOpenOrder>? _found;
  String? _note;
  bool _busy = false;

  @override
  void dispose() {
    _number.dispose();
    super.dispose();
  }

  Future<void> _search() async {
    final String number = _number.text.trim();
    if (number.isEmpty || _busy) return;
    setState(() {
      _busy = true;
      _note = null;
      _found = null;
    });
    try {
      final ({List<PosOpenOrder> orders, String note}) r = await PosScope.of(
        context,
      ).data.orders.paidByNumber(number);
      if (!mounted) return;
      setState(() {
        _busy = false;
        _found = r.orders;
        _note = r.orders.isNotEmpty
            ? null
            : r.note.isNotEmpty
            ? r.note
            : "Bunday raqamli to'langan chek topilmadi. Raqamni chekdan qayta ko'ring.";
      });
    } on PosException catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _note = e is PosNetworkException
            ? 'Aloqa yo\'q: eski chek serverdan qidiriladi, internet kerak.'
            : e is PosValidationException
            ? e.firstError
            : e.message;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Scaffold(
      appBar: AppBar(title: const Text('Eski chekni topish')),
      body: OfflineStatusBuilder(
        builder: (BuildContext context, OfflineStatus _) {
          final bool limited = limitedMode(context);
          return ListView(
            padding: const EdgeInsets.all(16),
            children: <Widget>[
              Text(
                "Chekdagi buyurtma raqamini yozing (masalan, POSAB12CD), to'liq yoki boshini. Fiskal chek raqami va "
                'navbat raqami ham bo\'ladi. Topilgan chekni oching: chek nusxasi va pulni qaytarish o\'sha yerda.',
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 16),
              if (limited) ...<Widget>[
                const NoticeBanner(
                  key: ValueKey<String>('old-receipt-offline'),
                  icon: Icons.cloud_off_rounded,
                  tone: StatusTone.warning,
                  message:
                      "Internet yo'q. Eski chekni topish va pulni qaytarish uchun internet kerak: qaytarilgan pul "
                      "ikki marta yozilib qolmasligi uchun server tekshiradi.",
                ),
                const SizedBox(height: 16),
              ],
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Expanded(
                    child: TextField(
                      key: const ValueKey<String>('old-receipt-number'),
                      controller: _number,
                      autofocus: true,
                      enabled: !limited,
                      textCapitalization: TextCapitalization.characters,
                      textInputAction: TextInputAction.search,
                      decoration: const InputDecoration(
                        labelText: 'Chekdagi raqam',
                      ),
                      onSubmitted: (_) => unawaited(_search()),
                    ),
                  ),
                  const SizedBox(width: 12),
                  RzButton(
                    key: const ValueKey<String>('old-receipt-search'),
                    label: 'Qidirish',
                    icon: Icons.search_rounded,
                    size: RzButtonSize.lg,
                    onPressed: limited || _busy ? null : _search,
                  ),
                ],
              ),
              const SizedBox(height: 16),
              if (_note != null)
                Text(
                  _note!,
                  key: const ValueKey<String>('old-receipt-note'),
                  style: RzType.body.copyWith(color: c.fg),
                ),
              for (final PosOpenOrder o in _found ?? const <PosOpenOrder>[])
                ListTile(
                  key: ValueKey<String>('old-receipt-${o.uuid}'),
                  leading: Icon(
                    o.paymentStatus == 'refunded'
                        ? Icons.money_off_rounded
                        : Icons.receipt_long_outlined,
                    color: c.fgMuted,
                  ),
                  title: Text(
                    '${o.queueNumber == null ? '#${o.shortCode ?? ''}' : orderNumberTitle(o.queueNumber!)} · ${o.totalPrice.format()}',
                    style: RzType.body.copyWith(color: c.fg),
                  ),
                  subtitle: Text(
                    <String>[
                      if (o.queueNumber != null && o.shortCode != null)
                        '#${o.shortCode}',
                      if (o.businessDate != null)
                        o.businessDate!.split('-').reversed.join('.'),
                      if (o.closedAt != null) hm(o.closedAt!),
                      ?o.table?.name,
                      channelLabel(o.channel),
                      if (o.paymentStatus == 'refunded') 'pul qaytarilgan',
                    ].join(' · '),
                    style: RzType.footnote.copyWith(color: c.fgMuted),
                  ),
                  trailing: const Icon(Icons.chevron_right_rounded),
                  onTap: () => unawaited(
                    CashierRoutes.openBilling<void>(context, orderUuid: o.uuid),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
