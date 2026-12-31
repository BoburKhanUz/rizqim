// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_partner_alert_settings_sms_phones_n_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1PartnerAlertSettingsSmsPhonesNResponse
_$DeleteV1PartnerAlertSettingsSmsPhonesNResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1PartnerAlertSettingsSmsPhonesNResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data380.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1PartnerAlertSettingsSmsPhonesNResponseToJson(
  DeleteV1PartnerAlertSettingsSmsPhonesNResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
