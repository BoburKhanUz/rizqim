// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_deletion_cancel_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MeDeletionCancelResponse _$PostV1MeDeletionCancelResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MeDeletionCancelResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data30.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1MeDeletionCancelResponseToJson(
  PostV1MeDeletionCancelResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
