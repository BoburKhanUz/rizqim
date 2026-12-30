import 'package:pos_data/pos_data.dart';

/// What the cashier is told when the fiscal provider said no: it does not come by itself, and the guest has paid.
/// A receipt nobody answered about keeps the words of each screen.
String refusedReceiptText(PosFiscalState fiscal) {
  final String? reason = fiscal.reasonText?.replaceFirst(
    RegExp(r'[.\s]+$'),
    '',
  );
  return "Chek rad etildi${reason == null || reason.isEmpty ? '' : ': $reason'}. "
      "Pul olingan, mijozdan qayta so'ramang. Menejerga ayting.";
}

/// The mark by hand is offered for this bill: its money is in, its receipt failed or went unanswered, and the server
/// knows such a mark ([BillingRepository.fiscalWaysOut]; it is a newer server's only).
bool canMarkByHand(PosBill bill, {required bool waysOut}) =>
    waysOut &&
    bill.awaitingReceipt &&
    bill.fiscal.isPending &&
    (bill.fiscal.status == 'failed' ||
        bill.fiscal.receipt?.failureKind != null);
