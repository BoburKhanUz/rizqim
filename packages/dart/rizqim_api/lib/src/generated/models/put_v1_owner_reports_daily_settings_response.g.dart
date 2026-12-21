// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_owner_reports_daily_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1OwnerReportsDailySettingsResponse
_$PutV1OwnerReportsDailySettingsResponseFromJson(Map<String, dynamic> json) =>
    PutV1OwnerReportsDailySettingsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data191.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PutV1OwnerReportsDailySettingsResponseToJson(
  PutV1OwnerReportsDailySettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
