import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import 'banquet_printing.dart';
import 'cash_payout.dart';

/// The three requests that give a banquet's money back ([PayoutBody] `op`): the settlement, the return of the advances
/// over the total, the cancellation.
PayoutBody settleBody(PosScope scope) => <String, Object?>{
  'op': 'settle',
  'shift_uuid': scope.session.shift?.uuid,
};

/// [released]: the money of the final bill was given back, so the advances are the guest's (for the words).
PayoutBody excessBody({required bool released}) => <String, Object?>{
  'op': 'excess',
  'released': released,
};

PayoutBody cancelBody({
  required String reason,
  String? retained,
  String? overrideReason,
}) => <String, Object?>{
  'op': 'cancel',
  'reason': reason,
  'retained': retained,
  'override_reason': overrideReason,
};

/// Sends [body], or first the event's unanswered request ([CashPayout.send]; `null` body: only that), prints the receipts
/// of what it gave back, opens the drawer once and tells the cashier. The server's answer: [PosSettleResult],
/// [PosBanquetSettlement] or [PosBanquetSchedule] by the request that was answered; `null`: the cashier did not go on.
Future<Object?> payBanquetOut(
  BuildContext context,
  PosBanquetEvent event,
  PayoutBody? body, {
  PosMoney? held,
}) async {
  final PosScope scope = PosScope.of(context);
  final CashPayout payout = CashPayout(scope, event.uuid);
  final PayoutBody? asked = payout.unanswered ?? body;
  if (asked == null) return null;
  Future<List<PosBanquetPaymentEntry>> refunds() async =>
      <PosBanquetPaymentEntry>[
        for (final PosBanquetPaymentEntry e
            in (await scope.data.banquetPayments.schedule(event.uuid)).entries)
          if (e.type == 'refund') e,
      ];
  PayoutBody sent = asked;
  final Object? answer = await payout.send<Object>(
    context,
    // Right before the request, not before the question: another till may pay out meanwhile
    body: () async => <String, Object?>{
      ...asked,
      if (asked['op'] == 'excess')
        'before': <String>[
          for (final PosBanquetPaymentEntry e in await refunds()) e.uuid,
        ],
    },
    held: held,
    confirmLabel: asked['op'] == 'cancel'
        ? 'Baribir bekor qilish'
        : 'Baribir qaytarish',
    request: (PayoutBody b, String? token, String key) =>
        switch ((sent = b)['op']) {
          'settle' => scope.data.banquetOps.settle(
            event.uuid,
            shiftUuid: b['shift_uuid'] as String?,
            approvalToken: token,
            idempotencyKey: key,
          ),
          'cancel' => scope.data.banquetPayments.cancel(
            event.uuid,
            reason: '${b['reason']}',
            retained: b['retained'] as String?,
            overrideReason: b['override_reason'] as String?,
            cashShortOk: b['cash_short_ok'] == true,
            approvalToken: token,
            idempotencyKey: key,
          ),
          _ => scope.data.banquetOps.refundExcess(
            event.uuid,
            cashShortOk: b['cash_short_ok'] == true,
            approvalToken: token,
            idempotencyKey: key,
          ),
        },
  );
  if (answer == null || !context.mounted) return answer;
  final (List<PosBanquetPaymentEntry> given, String? words) = switch (answer) {
    final PosSettleResult r => (
      r.refundEntries,
      r.refundEntries.isEmpty ? null : 'Ortiqcha zaklad qaytarildi.',
    ),
    final PosBanquetSchedule s => (
      <PosBanquetPaymentEntry>[
        for (final PosBanquetPaymentEntry e in s.entries)
          if (e.type == 'refund' || e.type == 'retain') e,
      ],
      _cancelled(s.entries),
    ),
    final PosBanquetSettlement s => (
      // What this very request wrote; an older server does not say: what is new in the list
      s.refundEntries ??
          <PosBanquetPaymentEntry>[
            for (final PosBanquetPaymentEntry e in await refunds())
              if (!(sent['before']! as List<Object?>).contains(e.uuid)) e,
          ],
      sent['released'] == true
          ? 'Zaklad mijozga qaytarildi.'
          : 'Ortiqcha zaklad qaytarildi.',
    ),
    _ => (const <PosBanquetPaymentEntry>[], null),
  };
  if (answer is PosBanquetSettlement && given.isEmpty) {
    final PosBanquetPaymentEntry? last = (await refunds()).lastOrNull;
    if (context.mounted) await _nothingGiven(context, event, last);
    return answer;
  }
  bool opened = false;
  for (final PosBanquetPaymentEntry e in given) {
    if (!context.mounted) return answer;
    final bool drawer = !opened && e.type == 'refund' && e.tender == 'cash';
    await printBanquetEntry(
      context,
      event: event,
      entry: e,
      openDrawer: drawer,
    );
    opened = opened || drawer;
  }
  if (words != null && context.mounted) showPosMessage(context, words);
  return answer;
}

String _cancelled(List<PosBanquetPaymentEntry> entries) {
  PosMoney of(String type) => PosMoney.sum(<PosMoney>[
    for (final PosBanquetPaymentEntry e in entries)
      if (e.type == type) e.amount,
  ]);
  final PosMoney back = of('refund');
  final PosMoney kept = of('retain');
  return back.isZero && kept.isZero
      ? 'Tadbir bekor qilindi, zal bo\'shadi.'
      : 'Tadbir bekor qilindi: qaytarildi ${back.format()}, ushlab qolindi ${kept.format()}.';
}

/// The request wrote nothing: the money had been given back before, by [last]. Another till is named only when the
/// entry's shift says so; this till's own is a question for the cashier, with the receipt offered.
Future<void> _nothingGiven(
  BuildContext context,
  PosBanquetEvent event,
  PosBanquetPaymentEntry? last,
) async {
  final String? shift = last?.shiftUuid;
  if (last == null) {
    showPosMessage(context, 'Pul qaytarilmadi.');
  } else if (shift != null &&
      shift != PosScope.of(context).session.shift?.uuid) {
    showPosMessage(
      context,
      'Pul boshqa kassada qaytarilgan. Bu kassadan pul bermang.',
    );
  } else if (await confirmAction(
        context,
        title: 'Pul avvalroq qaytarilgan',
        message:
            "${last.amount.format()} ${shift == null ? '' : 'shu kassa smenasidan '}qaytarilgan deb yozilgan. "
            'Mijozga berilganini tekshiring.',
        confirmLabel: 'Chekni chiqarish',
      ) &&
      context.mounted) {
    await printBanquetEntry(context, event: event, entry: last, copy: true);
  }
}
