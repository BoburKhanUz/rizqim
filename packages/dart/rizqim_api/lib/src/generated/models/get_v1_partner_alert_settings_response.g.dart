// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_partner_alert_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PartnerAlertSettingsResponse _$GetV1PartnerAlertSettingsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PartnerAlertSettingsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data345.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1PartnerAlertSettingsResponseToJson(
  GetV1PartnerAlertSettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
