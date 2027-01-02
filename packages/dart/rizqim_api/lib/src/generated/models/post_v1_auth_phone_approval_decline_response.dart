// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data25.dart';

part 'post_v1_auth_phone_approval_decline_response.g.dart';

@JsonSerializable()
class PostV1AuthPhoneApprovalDeclineResponse {
  const PostV1AuthPhoneApprovalDeclineResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AuthPhoneApprovalDeclineResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AuthPhoneApprovalDeclineResponseFromJson(json);

  final bool success;
  final String message;
  final Data25 data;

  Map<String, Object?> toJson() =>
      _$PostV1AuthPhoneApprovalDeclineResponseToJson(this);
}
