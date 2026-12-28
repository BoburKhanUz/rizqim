// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_partner_alert_settings_sms_phones_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PartnerAlertSettingsSmsPhonesResponse
_$PostV1PartnerAlertSettingsSmsPhonesResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PartnerAlertSettingsSmsPhonesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data342.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PartnerAlertSettingsSmsPhonesResponseToJson(
  PostV1PartnerAlertSettingsSmsPhonesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
