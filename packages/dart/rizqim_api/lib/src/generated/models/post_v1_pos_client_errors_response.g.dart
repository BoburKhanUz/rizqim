// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_client_errors_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosClientErrorsResponse _$PostV1PosClientErrorsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosClientErrorsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data301.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosClientErrorsResponseToJson(
  PostV1PosClientErrorsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
