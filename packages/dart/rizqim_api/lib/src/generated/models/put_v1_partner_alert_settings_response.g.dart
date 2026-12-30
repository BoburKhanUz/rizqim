// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_partner_alert_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1PartnerAlertSettingsResponse _$PutV1PartnerAlertSettingsResponseFromJson(
  Map<String, dynamic> json,
) => PutV1PartnerAlertSettingsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data352.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1PartnerAlertSettingsResponseToJson(
  PutV1PartnerAlertSettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
