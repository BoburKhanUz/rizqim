// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_deletion_code_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MeDeletionCodeResponse _$PostV1MeDeletionCodeResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MeDeletionCodeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: (json['data'] as List<dynamic>).map((e) => e as String).toList(),
);

Map<String, dynamic> _$PostV1MeDeletionCodeResponseToJson(
  PostV1MeDeletionCodeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
