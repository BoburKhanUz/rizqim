// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_alerts_id_mute_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffAlertsIdMuteResponse _$PostV1StaffAlertsIdMuteResponseFromJson(
  Map<String, dynamic> json,
) => PostV1StaffAlertsIdMuteResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: json['data'],
);

Map<String, dynamic> _$PostV1StaffAlertsIdMuteResponseToJson(
  PostV1StaffAlertsIdMuteResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
