// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_customer_accounts_uuid_reminder_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosCustomerAccountsUuidReminderResponse
_$PostV1PosCustomerAccountsUuidReminderResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosCustomerAccountsUuidReminderResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data360.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosCustomerAccountsUuidReminderResponseToJson(
  PostV1PosCustomerAccountsUuidReminderResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
