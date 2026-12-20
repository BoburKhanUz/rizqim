// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_reports_daily_settings_test_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerReportsDailySettingsTestRequestBody
_$V1OwnerReportsDailySettingsTestRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerReportsDailySettingsTestRequestBody(
  date: json['date'] == null ? null : DateTime.parse(json['date'] as String),
);

Map<String, dynamic> _$V1OwnerReportsDailySettingsTestRequestBodyToJson(
  V1OwnerReportsDailySettingsTestRequestBody instance,
) => <String, dynamic>{'date': instance.date?.toIso8601String()};
