// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'update_alert_settings_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

UpdateAlertSettingsRequest _$UpdateAlertSettingsRequestFromJson(
  Map<String, dynamic> json,
) => UpdateAlertSettingsRequest(
  branchId: (json['branch_id'] as num).toInt(),
  smsEnabled: json['sms_enabled'] as bool,
);

Map<String, dynamic> _$UpdateAlertSettingsRequestToJson(
  UpdateAlertSettingsRequest instance,
) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sms_enabled': instance.smsEnabled,
};
