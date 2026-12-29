// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_staff_alerts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1StaffAlertsResponse _$GetV1StaffAlertsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1StaffAlertsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data517.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1StaffAlertsResponseToJson(
  GetV1StaffAlertsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
