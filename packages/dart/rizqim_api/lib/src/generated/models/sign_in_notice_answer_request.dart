// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sign_in_notice_answer_request_answer.dart';

part 'sign_in_notice_answer_request.g.dart';

/// The body of POST /me/sign-in-notice/{id}/answer (PHASE9 plan 6.1, route 6).
@JsonSerializable()
class SignInNoticeAnswerRequest {
  const SignInNoticeAnswerRequest({required this.answer});

  factory SignInNoticeAnswerRequest.fromJson(Map<String, Object?> json) =>
      _$SignInNoticeAnswerRequestFromJson(json);

  /// `me`: the notice is closed. `not_me`: every app session of the account ends, every device is forgotten.
  final SignInNoticeAnswerRequestAnswer answer;

  Map<String, Object?> toJson() => _$SignInNoticeAnswerRequestToJson(this);
}
