// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_hourly_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsHourlyResponse _$GetV1OwnerReportsHourlyResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsHourlyResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data205.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsHourlyResponseToJson(
  GetV1OwnerReportsHourlyResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
