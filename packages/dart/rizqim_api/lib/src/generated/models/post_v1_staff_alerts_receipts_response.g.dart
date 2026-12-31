// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_staff_alerts_receipts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1StaffAlertsReceiptsResponse _$PostV1StaffAlertsReceiptsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1StaffAlertsReceiptsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data543.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1StaffAlertsReceiptsResponseToJson(
  PostV1StaffAlertsReceiptsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
