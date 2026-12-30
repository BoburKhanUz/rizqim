// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_alerts_test_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffAlertsTestResponse _$PostV1StaffAlertsTestResponseFromJson(
  Map<String, dynamic> json,
) => PostV1StaffAlertsTestResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data527.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1StaffAlertsTestResponseToJson(
  PostV1StaffAlertsTestResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
