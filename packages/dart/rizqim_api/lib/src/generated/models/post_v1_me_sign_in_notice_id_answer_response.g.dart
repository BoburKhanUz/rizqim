// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_me_sign_in_notice_id_answer_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1MeSignInNoticeIdAnswerResponse
_$PostV1MeSignInNoticeIdAnswerResponseFromJson(Map<String, dynamic> json) =>
    PostV1MeSignInNoticeIdAnswerResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: json['data'],
    );

Map<String, dynamic> _$PostV1MeSignInNoticeIdAnswerResponseToJson(
  PostV1MeSignInNoticeIdAnswerResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
