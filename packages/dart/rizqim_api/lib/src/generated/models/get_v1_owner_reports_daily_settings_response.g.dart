// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_daily_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsDailySettingsResponse
_$GetV1OwnerReportsDailySettingsResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerReportsDailySettingsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data218.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerReportsDailySettingsResponseToJson(
  GetV1OwnerReportsDailySettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
