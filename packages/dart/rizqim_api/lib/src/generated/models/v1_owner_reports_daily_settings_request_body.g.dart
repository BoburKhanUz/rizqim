// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_reports_daily_settings_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerReportsDailySettingsRequestBody
_$V1OwnerReportsDailySettingsRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerReportsDailySettingsRequestBody(
      enabled: json['enabled'] as bool,
      sendTime: SendTime.fromJson(json['send_time'] as String),
      recipients: Recipients.fromJson(json['recipients'] as String),
      branchIds: (json['branch_ids'] as List<dynamic>?)
          ?.map((e) => (e as num).toInt())
          .toList(),
      perBranch: json['per_branch'] as bool?,
      includeProfit: json['include_profit'] as bool?,
      includeLowStock: json['include_low_stock'] as bool?,
    );

Map<String, dynamic> _$V1OwnerReportsDailySettingsRequestBodyToJson(
  V1OwnerReportsDailySettingsRequestBody instance,
) => <String, dynamic>{
  'enabled': instance.enabled,
  'send_time': instance.sendTime,
  'recipients': instance.recipients,
  'branch_ids': instance.branchIds,
  'per_branch': instance.perBranch,
  'include_profit': instance.includeProfit,
  'include_low_stock': instance.includeLowStock,
};
