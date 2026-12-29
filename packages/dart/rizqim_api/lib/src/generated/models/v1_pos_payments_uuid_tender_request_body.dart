// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'to.dart';

part 'v1_pos_payments_uuid_tender_request_body.g.dart';

@JsonSerializable()
class V1PosPaymentsUuidTenderRequestBody {
  const V1PosPaymentsUuidTenderRequestBody({
    required this.from,
    required this.to,
    required this.reason,
    this.cardType,
    this.transactionId,
    this.cardLast4,
    this.reference,
    this.approvalToken,
    this.shiftUuid,
  });

  factory V1PosPaymentsUuidTenderRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosPaymentsUuidTenderRequestBodyFromJson(json);

  final String from;
  final To to;
  @JsonKey(name: 'card_type')
  final String? cardType;
  @JsonKey(name: 'transaction_id')
  final String? transactionId;
  @JsonKey(name: 'card_last4')
  final String? cardLast4;
  final String? reference;
  final String reason;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;
  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;

  Map<String, Object?> toJson() =>
      _$V1PosPaymentsUuidTenderRequestBodyToJson(this);
}
