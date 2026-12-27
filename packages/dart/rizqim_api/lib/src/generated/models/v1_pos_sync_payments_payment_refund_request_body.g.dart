// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_sync_payments_payment_refund_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosSyncPaymentsPaymentRefundRequestBody
_$V1PosSyncPaymentsPaymentRefundRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosSyncPaymentsPaymentRefundRequestBody(
  reason: json['reason'] as String,
  shiftUuid: json['shift_uuid'] as String?,
);

Map<String, dynamic> _$V1PosSyncPaymentsPaymentRefundRequestBodyToJson(
  V1PosSyncPaymentsPaymentRefundRequestBody instance,
) => <String, dynamic>{
  'reason': instance.reason,
  'shift_uuid': instance.shiftUuid,
};
