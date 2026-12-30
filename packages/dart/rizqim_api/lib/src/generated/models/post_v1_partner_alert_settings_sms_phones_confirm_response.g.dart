// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_partner_alert_settings_sms_phones_confirm_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PartnerAlertSettingsSmsPhonesConfirmResponse
_$PostV1PartnerAlertSettingsSmsPhonesConfirmResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PartnerAlertSettingsSmsPhonesConfirmResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data351.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PartnerAlertSettingsSmsPhonesConfirmResponseToJson(
  PostV1PartnerAlertSettingsSmsPhonesConfirmResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
