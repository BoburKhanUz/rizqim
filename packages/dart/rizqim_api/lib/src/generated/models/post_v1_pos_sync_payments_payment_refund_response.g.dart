// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_sync_payments_payment_refund_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosSyncPaymentsPaymentRefundResponse
_$PostV1PosSyncPaymentsPaymentRefundResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosSyncPaymentsPaymentRefundResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data510.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosSyncPaymentsPaymentRefundResponseToJson(
  PostV1PosSyncPaymentsPaymentRefundResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
