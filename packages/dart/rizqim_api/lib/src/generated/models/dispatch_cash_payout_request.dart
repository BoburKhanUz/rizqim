// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_payout_request.g.dart';

/// POST /dispatch/cash/{courier_id}/payout (K2): cash given back to the courier, without a till.
@JsonSerializable()
class DispatchCashPayoutRequest {
  const DispatchCashPayoutRequest({required this.amount, this.note});

  factory DispatchCashPayoutRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashPayoutRequestFromJson(json);

  /// What the courier is given, a decimal string in whole so'm.
  final String amount;
  final String? note;

  Map<String, Object?> toJson() => _$DispatchCashPayoutRequestToJson(this);
}
