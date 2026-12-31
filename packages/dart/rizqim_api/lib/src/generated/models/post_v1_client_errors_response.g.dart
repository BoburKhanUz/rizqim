// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_client_errors_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1ClientErrorsResponse _$PostV1ClientErrorsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1ClientErrorsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data16.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1ClientErrorsResponseToJson(
  PostV1ClientErrorsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
