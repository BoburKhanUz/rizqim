import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import 'banquet_printing.dart';
import 'cash_payout.dart';

/// The three requests that give a banquet's money back ([PayoutBody] `op`): the settlement, the return of the advances
/// over the total, the cancellation.
PayoutBody settleBody(PosScope scope, PosBanquetSettlement s) =>
    <String, Object?>{
      'op': 'settle',
      'shift_uuid': scope.session.shift?.uuid,
      'was': _state(s),
      'words': _settleWords(s),
    };

/// The advances over the total. After the money of the final bill was given back they are the guest's.
PayoutBody excessBody(PosBanquetSettlement s) => <String, Object?>{
  'op': 'excess',
  'released': releasedAdvances(s),
  'words': _excessWords(s),
};

/// [refund]: what is given back, as the cashier saw it.
PayoutBody cancelBody({
  required PosMoney refund,
  required String reason,
  String? retained,
  String? overrideReason,
}) => <String, Object?>{
  'op': 'cancel',
  'reason': reason,
  'retained': retained,
  'override_reason': overrideReason,
  'words': _cancelWords(refund),
};

/// Yakunlangandan keyin yakuniy schyot puli qaytarilgan: zaklad bo'shagan va mijozga berilishi kerak (tadbir
/// summasidan ortig'i emas).
bool releasedAdvances(PosBanquetSettlement s) =>
    s.excess.isPositive && !(s.advances - s.total).isPositive;

String _state(PosBanquetSettlement s) => '${s.status.wire}/${s.excessStatus}';

String _settleWords(PosBanquetSettlement s) =>
    s.excess.isPositive && s.excessStatus != 'refunded'
    ? 'Yakuniy schyot, ortiqcha zakladni qaytarish, ${s.excess.format()}'
    : 'Yakuniy schyot';

String _excessWords(PosBanquetSettlement s) =>
    '${releasedAdvances(s) ? 'Zakladni' : 'Ortiqcha zakladni'} qaytarish, ${s.excess.format()}';

String _cancelWords(PosMoney refund) => refund.isPositive
    ? 'Tadbirni bekor qilish, zakladni qaytarish, ${refund.format()}'
    : 'Tadbirni bekor qilish, pul qaytarilmaydi';

/// [CashPayout.clear]: `null` when the server shows [kept] done (sent again it gives the receipt), else what it would do
/// now, with today's sum.
Future<String?> _notDone(
  PosScope scope,
  String event,
  PayoutBody kept,
  Future<List<PosBanquetPaymentEntry>> Function() refunds,
) async {
  if (kept['op'] == 'cancel') {
    final PosBanquetEvent now = await scope.data.banquets.show(event);
    if (now.status == PosBanquetStatus.cancelled) return null;
    try {
      return _cancelWords(
        (await scope.data.banquetPayments.cancellationQuote(
          event,
          retained: kept['retained'] as String?,
        )).refund,
      );
    } on PosConflict {
      return '${kept['words']}'; // it cannot be cancelled any more: sent, it is refused in words
    } on PosRejected {
      return '${kept['words']}'; // less is paid now than the sum it keeps: refused the same way
    }
  }
  if (kept['op'] == 'excess') {
    final List<Object?> before = kept['before']! as List<Object?>;
    if ((await refunds()).any(
      (PosBanquetPaymentEntry e) => !before.contains(e.uuid),
    )) {
      return null;
    }
  }
  final PosBanquetSettlement s = await scope.data.banquetOps.settlement(event);
  if (kept['op'] == 'excess') return _excessWords(s);
  // Settled, and sent again it moves no money that was not moved by it
  final bool done =
      s.status != PosSettlementStatus.none &&
      (_state(s) != kept['was'] || s.excessStatus != 'pending');
  return done ? null : _settleWords(s);
}

/// Sends [body], or the event's unanswered request when that one comes first ([CashPayout.clear]; `null` body: only that),
/// prints the receipts of what it gave back, opens the drawer once and tells the cashier. The server's answer: [PosSettleResult],
/// [PosBanquetSettlement] or [PosBanquetSchedule] by the request that was answered; `null`: the cashier did not go on.
Future<Object?> payBanquetOut(
  BuildContext context,
  PosBanquetEvent event,
  PayoutBody? body, {
  PosMoney? held,
}) async {
  final PosScope scope = PosScope.of(context);
  final CashPayout payout = CashPayout(scope, event.uuid);
  Future<List<PosBanquetPaymentEntry>> refunds() async =>
      <PosBanquetPaymentEntry>[
        for (final PosBanquetPaymentEntry e
            in (await scope.data.banquetPayments.schedule(event.uuid)).entries)
          if (e.type == 'refund') e,
      ];
  final bool go = await payout.clear(
    context,
    body,
    notDone: (PayoutBody kept) => _notDone(scope, event.uuid, kept, refunds),
  );
  final PayoutBody? asked = payout.unanswered ?? body;
  if (!go || asked == null || !context.mounted) return null;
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
