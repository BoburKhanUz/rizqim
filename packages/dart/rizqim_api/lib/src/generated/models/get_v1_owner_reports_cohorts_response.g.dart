// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_cohorts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsCohortsResponse _$GetV1OwnerReportsCohortsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsCohortsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data199.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsCohortsResponseToJson(
  GetV1OwnerReportsCohortsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
