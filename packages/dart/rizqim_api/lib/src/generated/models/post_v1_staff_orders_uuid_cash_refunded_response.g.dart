// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_orders_uuid_cash_refunded_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffOrdersUuidCashRefundedResponse
_$PostV1StaffOrdersUuidCashRefundedResponseFromJson(
  Map<String, dynamic> json,
) => PostV1StaffOrdersUuidCashRefundedResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data527.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1StaffOrdersUuidCashRefundedResponseToJson(
  PostV1StaffOrdersUuidCashRefundedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
