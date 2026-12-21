// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_quality_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsQualityResponse _$GetV1OwnerReportsQualityResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsQualityResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data196.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsQualityResponseToJson(
  GetV1OwnerReportsQualityResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
