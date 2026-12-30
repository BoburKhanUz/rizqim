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

/// The mark by hand is offered for this bill: its money is in and the server says so ([PosBill.waysOut]). One that does
/// not tell: the receipt failed or went unanswered, and the server knows such a mark
/// ([BillingRepository.fiscalWaysOut]; it is a newer server's only).
bool canMarkByHand(PosBill bill, {required bool waysOut}) =>
    bill.awaitingReceipt &&
    (bill.waysOut?.mark ??
        (waysOut &&
            bill.fiscal.isPending &&
            (bill.fiscal.status == 'failed' ||
                bill.fiscal.receipt?.failureKind != null)));
