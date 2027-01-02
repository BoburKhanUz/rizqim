// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_auth_phone_approval_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AuthPhoneApprovalResponse _$PostV1AuthPhoneApprovalResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AuthPhoneApprovalResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data24.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AuthPhoneApprovalResponseToJson(
  PostV1AuthPhoneApprovalResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
