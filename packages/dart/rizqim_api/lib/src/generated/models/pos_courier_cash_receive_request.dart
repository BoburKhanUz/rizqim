// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pos_courier_cash_receive_request.g.dart';

/// POST /pos/courier-cash/{courier_id}/receive (K2): cash the courier handed over at the till.
@JsonSerializable()
class PosCourierCashReceiveRequest {
  const PosCourierCashReceiveRequest({
    required this.countedAmount,
    required this.shiftUuid,
    this.note,
    this.approvalToken,
  });

  factory PosCourierCashReceiveRequest.fromJson(Map<String, Object?> json) =>
      _$PosCourierCashReceiveRequestFromJson(json);

  /// The cash that was counted, a decimal string in whole so'm; with tiyin only a sum that is due to the tiyin (an old price).
  @JsonKey(name: 'counted_amount')
  final String countedAmount;

  /// The open shift whose drawer the cash goes into.
  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  final String? note;

  /// A manager's approval for pos.cash_in_out (POST /pos/approvals), when the caller does not hold it.
  @JsonKey(name: 'approval_token')
  final String? approvalToken;

  Map<String, Object?> toJson() => _$PosCourierCashReceiveRequestToJson(this);
}
