// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_issues_uuid_resolve_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchIssuesUuidResolveResponse
_$PostV1DispatchIssuesUuidResolveResponseFromJson(Map<String, dynamic> json) =>
    PostV1DispatchIssuesUuidResolveResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data43.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1DispatchIssuesUuidResolveResponseToJson(
  PostV1DispatchIssuesUuidResolveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
