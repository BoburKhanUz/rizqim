// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'method.dart';

part 'v1_pos_refunds_request_body.g.dart';

@JsonSerializable()
class V1PosRefundsRequestBody {
  const V1PosRefundsRequestBody({
    required this.paymentUuid,
    required this.amount,
    required this.reason,
    this.approvalToken,
    this.shiftUuid,
    this.method,
    this.cashShortOk,
  });

  factory V1PosRefundsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1PosRefundsRequestBodyFromJson(json);

  @JsonKey(name: 'payment_uuid')
  final String paymentUuid;
  final num amount;
  final String reason;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;
  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;

  /// Review L (LH 4): back in cash whatever it was paid with; the drawer holds less and the cashier knows
  final Method? method;
  @JsonKey(name: 'cash_short_ok')
  final bool? cashShortOk;

  Map<String, Object?> toJson() => _$V1PosRefundsRequestBodyToJson(this);
}
