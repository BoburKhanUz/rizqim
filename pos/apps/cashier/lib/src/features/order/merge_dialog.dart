import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// Wave L (finding 5): the question before two orders are merged. It names what the added order loses (its discount is
/// not carried over, a waived service charge is charged again) and the new total. [preview] never stops a merge: without
/// an answer the dialog says only what is always true.
Future<bool> confirmMerge(
  BuildContext context, {
  required FloorOrder source,
  required Future<PosMergePreview> preview,
}) async {
  final Future<PosMergePreview?> answer = preview
      .timeout(const Duration(seconds: 6))
      .then<PosMergePreview?>(
        (PosMergePreview p) => p,
        onError: (Object _) => null,
      );
  final String code = source.shortCode ?? 'Buyurtma';
  final String name = source.queueNumber == null
      ? code
      : '${orderNumberTitle(source.queueNumber!)}, #$code';
  return await showDialog<bool>(
        context: context,
        builder: (BuildContext context) => FutureBuilder<PosMergePreview?>(
          future: answer,
          builder: (BuildContext context, AsyncSnapshot<PosMergePreview?> snap) {
            final bool ready = snap.connectionState == ConnectionState.done;
            return AlertDialog(
              title: const Text('Birlashtirilsinmi?'),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      "$name (${source.totalPrice.format()}) shu buyurtmaga qo'shiladi va yopiladi.",
                    ),
                    if (!ready)
                      const Padding(
                        padding: EdgeInsets.only(top: 12),
                        child: Text('Yangi jami hisoblanmoqda…'),
                      )
                    else
                      for (final String line in mergeLines(snap.data))
                        Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: Text(line),
                        ),
                    if (snap.data?.totalAfter case final PosMoney total)
                      Padding(
                        padding: const EdgeInsets.only(top: 12),
                        child: Text(
                          'Yangi jami: ${total.format()}',
                          key: const ValueKey<String>('merge-total'),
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
                  label: 'Birlashtirish',
                  variant: snap.data?.losesSomething ?? false
                      ? RzButtonVariant.danger
                      : RzButtonVariant.primary,
                  onPressed: ready
                      ? () => Navigator.of(context).pop(true)
                      : null,
                ),
              ],
            );
          },
        ),
      ) ??
      false;
}

/// What the merge takes away, a sentence each; the new total has its own line.
List<String> mergeLines(PosMergePreview? p) {
  if (p == null) {
    return const <String>[
      "Unda chegirma yoki olib tashlangan xizmat haqi bo'lsa, ular o'tmaydi. Yangi jami birlashtirilgach ko'rinadi.",
    ];
  }
  final String? reason = p.lostDiscountReason;
  final PosMoney? before = p.totalBefore;
  return <String>[
    if (p.lostDiscount.isPositive)
      "Uning chegirmasi bekor bo'ladi: ${p.lostDiscount.format()}${reason == null ? '' : ' ($reason)'}.",
    for (final ({String label, PosMoney? amount}) w in p.lostWaivers)
      "Olib tashlangan ${w.label.toLowerCase()} yana hisoblanadi${w.amount == null ? '' : ': ${w.amount!.format()}'}.",
    if (p.totalAfter != null && p.discountAfter != p.discountBefore)
      "Shu buyurtmaning chegirmasi qo'shilgan taomlarga ham tegishli: ${p.discountBefore.format()} o'rniga ${p.discountAfter.format()}.",
    if (before != null) 'Hozir ikkalasi birga: ${before.format()}.',
    if (p.totalAfter == null) "Yangi jami birlashtirilgach ko'rinadi.",
  ];
}
