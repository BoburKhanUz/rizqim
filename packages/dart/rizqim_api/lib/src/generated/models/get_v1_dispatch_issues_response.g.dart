// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_issues_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchIssuesResponse _$GetV1DispatchIssuesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchIssuesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data53.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1DispatchIssuesResponseToJson(
  GetV1DispatchIssuesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
