// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_phone_change_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MePhoneChangeResponse _$PostV1MePhoneChangeResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MePhoneChangeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data100.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1MePhoneChangeResponseToJson(
  PostV1MePhoneChangeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
