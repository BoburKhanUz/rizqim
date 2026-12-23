// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_customer_accounts_uuid_reminder_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosCustomerAccountsUuidReminderResponse
_$GetV1PosCustomerAccountsUuidReminderResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PosCustomerAccountsUuidReminderResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data343.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1PosCustomerAccountsUuidReminderResponseToJson(
  GetV1PosCustomerAccountsUuidReminderResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
