// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_phone_change_prove_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MePhoneChangeProveResponse _$PostV1MePhoneChangeProveResponseFromJson(
  Map<String, dynamic> json,
) => PostV1MePhoneChangeProveResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data102.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1MePhoneChangeProveResponseToJson(
  PostV1MePhoneChangeProveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
