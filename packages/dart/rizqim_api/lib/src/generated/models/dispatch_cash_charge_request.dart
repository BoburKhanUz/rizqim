// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_charge_request.g.dart';

/// POST /dispatch/cash/{courier_id}/charge (K2): a sum the courier owes that no line of their account says.
@JsonSerializable()
class DispatchCashChargeRequest {
  const DispatchCashChargeRequest({
    required this.amount,
    required this.reason,
    this.orderUuid,
  });

  factory DispatchCashChargeRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashChargeRequestFromJson(json);

  /// What the courier owes more, a decimal string in whole so'm; with tiyin only what exactly closes an account the.
  /// store owes on.
  final String amount;

  /// Kept as the note of the line. The audit log has the sums and the order, not these words.
  final String reason;

  /// The order it is about, one the courier carried: charged once. Left out: no order.
  @JsonKey(name: 'order_uuid')
  final String? orderUuid;

  Map<String, Object?> toJson() => _$DispatchCashChargeRequestToJson(this);
}
