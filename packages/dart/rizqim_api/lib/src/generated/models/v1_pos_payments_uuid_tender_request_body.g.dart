// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_payments_uuid_tender_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosPaymentsUuidTenderRequestBody _$V1PosPaymentsUuidTenderRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosPaymentsUuidTenderRequestBody(
  from: json['from'] as String,
  to: To.fromJson(json['to'] as String),
  reason: json['reason'] as String,
  cardType: json['card_type'] as String?,
  transactionId: json['transaction_id'] as String?,
  cardLast4: json['card_last4'] as String?,
  reference: json['reference'] as String?,
  approvalToken: json['approval_token'] as String?,
  shiftUuid: json['shift_uuid'] as String?,
);

Map<String, dynamic> _$V1PosPaymentsUuidTenderRequestBodyToJson(
  V1PosPaymentsUuidTenderRequestBody instance,
) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'card_type': instance.cardType,
  'transaction_id': instance.transactionId,
  'card_last4': instance.cardLast4,
  'reference': instance.reference,
  'reason': instance.reason,
  'approval_token': instance.approvalToken,
  'shift_uuid': instance.shiftUuid,
};
