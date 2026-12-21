// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_reports_daily_settings_test_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerReportsDailySettingsTestResponse
_$PostV1OwnerReportsDailySettingsTestResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerReportsDailySettingsTestResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data202.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerReportsDailySettingsTestResponseToJson(
  PostV1OwnerReportsDailySettingsTestResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
