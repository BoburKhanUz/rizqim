// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_auth_phone_claim_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AuthPhoneClaimResponse _$PostV1AuthPhoneClaimResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AuthPhoneClaimResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data26.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AuthPhoneClaimResponseToJson(
  PostV1AuthPhoneClaimResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
