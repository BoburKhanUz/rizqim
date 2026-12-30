// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// T2: the summary rows of the statement (docs/ANALYTICS_PLAN.md 4.5), from the store's point of view: a positive amount is in the store's favour (its net position — wallet minus debt — goes up). Each row is the wallet lines it gathers minus the debt lines it gathers (signed ledger sums, no absolute values), so the rows add up to the change of the net position exactly. PAYOUT_NETTING is a transfer between the two accounts (the wallet goes down and the debt goes down by the same amount): it is shown as what the payout paid off the debt, and its effect on the net position is the difference of its two sides, 0 unless a payout's rows fall on both sides of the period's boundary.
///
@JsonEnum()
enum StatementSummaryRow {
  @JsonValue('collected_by_platform')
  collectedByPlatform('collected_by_platform'),
  @JsonValue('delivery_service')
  deliveryService('delivery_service'),
  @JsonValue('commission')
  commission('commission'),
  @JsonValue('commission_returned')
  commissionReturned('commission_returned'),
  @JsonValue('refund_clawback')
  refundClawback('refund_clawback'),
  @JsonValue('referral_legacy')
  referralLegacy('referral_legacy'),
  @JsonValue('subscriptions')
  subscriptions('subscriptions'),
  @JsonValue('subscription_voids')
  subscriptionVoids('subscription_voids'),
  @JsonValue('store_topups')
  storeTopups('store_topups'),
  @JsonValue('payout_netting')
  payoutNetting('payout_netting'),
  @JsonValue('payouts')
  payouts('payouts'),
  @JsonValue('adjustments')
  adjustments('adjustments'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StatementSummaryRow(this.json);

  factory StatementSummaryRow.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<StatementSummaryRow> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
