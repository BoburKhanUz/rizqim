// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_alerts_test_confirm_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffAlertsTestConfirmResponse
_$PostV1StaffAlertsTestConfirmResponseFromJson(Map<String, dynamic> json) =>
    PostV1StaffAlertsTestConfirmResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data537.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1StaffAlertsTestConfirmResponseToJson(
  PostV1StaffAlertsTestConfirmResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
