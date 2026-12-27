// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'post_v1_me_sign_in_notice_id_answer_response.g.dart';

@JsonSerializable()
class PostV1MeSignInNoticeIdAnswerResponse {
  const PostV1MeSignInNoticeIdAnswerResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MeSignInNoticeIdAnswerResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1MeSignInNoticeIdAnswerResponseFromJson(json);

  final bool success;
  final String message;
  final dynamic data;

  Map<String, Object?> toJson() =>
      _$PostV1MeSignInNoticeIdAnswerResponseToJson(this);
}
