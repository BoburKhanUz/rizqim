// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_sync_payments_payment_attach_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosSyncPaymentsPaymentAttachResponse
_$PostV1PosSyncPaymentsPaymentAttachResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosSyncPaymentsPaymentAttachResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data484.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosSyncPaymentsPaymentAttachResponseToJson(
  PostV1PosSyncPaymentsPaymentAttachResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
