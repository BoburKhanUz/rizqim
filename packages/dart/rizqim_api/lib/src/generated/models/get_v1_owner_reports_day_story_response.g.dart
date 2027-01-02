// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_day_story_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsDayStoryResponse _$GetV1OwnerReportsDayStoryResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsDayStoryResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data322.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsDayStoryResponseToJson(
  GetV1OwnerReportsDayStoryResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
