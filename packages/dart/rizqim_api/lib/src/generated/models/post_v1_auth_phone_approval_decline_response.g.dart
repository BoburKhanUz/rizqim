// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_auth_phone_approval_decline_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AuthPhoneApprovalDeclineResponse
_$PostV1AuthPhoneApprovalDeclineResponseFromJson(Map<String, dynamic> json) =>
    PostV1AuthPhoneApprovalDeclineResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data25.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AuthPhoneApprovalDeclineResponseToJson(
  PostV1AuthPhoneApprovalDeclineResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
