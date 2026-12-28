// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pos_courier_cash_payout_request.g.dart';

/// POST /pos/courier-cash/{courier_id}/payout (K2): cash given back to the courier from the till.
@JsonSerializable()
class PosCourierCashPayoutRequest {
  const PosCourierCashPayoutRequest({
    required this.amount,
    required this.shiftUuid,
    this.note,
    this.approvalToken,
  });

  factory PosCourierCashPayoutRequest.fromJson(Map<String, Object?> json) =>
      _$PosCourierCashPayoutRequestFromJson(json);

  /// What the courier is given, a decimal string in whole so'm.
  final String amount;

  /// The open shift whose drawer the cash comes from.
  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  final String? note;

  /// A manager's approval for pos.cash_in_out (POST /pos/approvals), when the caller does not hold it.
  @JsonKey(name: 'approval_token')
  final String? approvalToken;

  Map<String, Object?> toJson() => _$PosCourierCashPayoutRequestToJson(this);
}
