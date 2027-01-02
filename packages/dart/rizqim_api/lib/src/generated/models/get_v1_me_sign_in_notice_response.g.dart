// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_me_sign_in_notice_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1MeSignInNoticeResponse _$GetV1MeSignInNoticeResponseFromJson(
  Map<String, dynamic> json,
) => GetV1MeSignInNoticeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data103.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1MeSignInNoticeResponseToJson(
  GetV1MeSignInNoticeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
