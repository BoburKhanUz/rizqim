// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// T2 (docs/BILLING.md "Davr akti"): the lines of a store's money statement. Every ledger row falls in exactly one line; classify() is the only place that decides which (the SQL only groups rows by the features it reads). A line's amount is the signed sum of its rows in the ledger's own sign (wallet: + = wallet up; debt: + = debt up). OTHER is the net for whatever no writer produces (an unknown type, a type on the wrong account, a refund or a subscription row of amount 0): a statement with such a row refuses itself. PLATFORM_REFERRAL_BONUS never moves the store's money (the platform's own cost) and is shown to the RIZQIM team only.
///
@JsonEnum()
enum StatementLine {
  @JsonValue('wallet_collected')
  walletCollected('wallet_collected'),
  @JsonValue('wallet_delivery_service')
  walletDeliveryService('wallet_delivery_service'),
  @JsonValue('wallet_commission')
  walletCommission('wallet_commission'),
  @JsonValue('wallet_commission_returned')
  walletCommissionReturned('wallet_commission_returned'),
  @JsonValue('wallet_refund_clawback')
  walletRefundClawback('wallet_refund_clawback'),
  @JsonValue('wallet_payout_netting')
  walletPayoutNetting('wallet_payout_netting'),
  @JsonValue('wallet_payouts')
  walletPayouts('wallet_payouts'),
  @JsonValue('wallet_adjustments')
  walletAdjustments('wallet_adjustments'),
  @JsonValue('debt_delivery_service')
  debtDeliveryService('debt_delivery_service'),
  @JsonValue('debt_delivery_service_returned')
  debtDeliveryServiceReturned('debt_delivery_service_returned'),
  @JsonValue('debt_commission')
  debtCommission('debt_commission'),
  @JsonValue('debt_referral_legacy')
  debtReferralLegacy('debt_referral_legacy'),
  @JsonValue('debt_commission_returned')
  debtCommissionReturned('debt_commission_returned'),
  @JsonValue('debt_refund_clawback')
  debtRefundClawback('debt_refund_clawback'),
  @JsonValue('debt_collected_netting')
  debtCollectedNetting('debt_collected_netting'),
  @JsonValue('debt_payout_netting')
  debtPayoutNetting('debt_payout_netting'),
  @JsonValue('debt_store_topups')
  debtStoreTopups('debt_store_topups'),
  @JsonValue('debt_subscriptions')
  debtSubscriptions('debt_subscriptions'),
  @JsonValue('debt_subscription_voids')
  debtSubscriptionVoids('debt_subscription_voids'),
  @JsonValue('debt_adjustments')
  debtAdjustments('debt_adjustments'),
  @JsonValue('platform_referral_bonus')
  platformReferralBonus('platform_referral_bonus'),
  @JsonValue('other')
  other('other'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StatementLine(this.json);

  factory StatementLine.fromJson(String json) =>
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
  static List<StatementLine> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
