// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_receive_request.g.dart';

/// POST /dispatch/cash/{courier_id}/receive (K2): cash the courier handed over, without a till.
@JsonSerializable()
class DispatchCashReceiveRequest {
  const DispatchCashReceiveRequest({required this.countedAmount, this.note});

  factory DispatchCashReceiveRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashReceiveRequestFromJson(json);

  /// The cash that was counted, a decimal string in whole so'm; with tiyin only a sum that is due to the tiyin (an old price).
  @JsonKey(name: 'counted_amount')
  final String countedAmount;
  final String? note;

  Map<String, Object?> toJson() => _$DispatchCashReceiveRequestToJson(this);
}
