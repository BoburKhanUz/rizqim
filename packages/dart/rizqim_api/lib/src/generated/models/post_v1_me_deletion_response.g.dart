// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_deletion_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MeDeletionResponse _$PostV1MeDeletionResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MeDeletionResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data92.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1MeDeletionResponseToJson(
  PostV1MeDeletionResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
