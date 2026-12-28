// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_alerts_id_ack_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffAlertsIdAckResponse _$PostV1StaffAlertsIdAckResponseFromJson(
  Map<String, dynamic> json,
) => PostV1StaffAlertsIdAckResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data507.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1StaffAlertsIdAckResponseToJson(
  PostV1StaffAlertsIdAckResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
