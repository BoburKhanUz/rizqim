// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_phone_change_finish_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MePhoneChangeFinishResponse _$PostV1MePhoneChangeFinishResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MePhoneChangeFinishResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data101.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1MePhoneChangeFinishResponseToJson(
  PostV1MePhoneChangeFinishResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
