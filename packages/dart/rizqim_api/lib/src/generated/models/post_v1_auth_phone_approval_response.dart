// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data24.dart';

part 'post_v1_auth_phone_approval_response.g.dart';

@JsonSerializable()
class PostV1AuthPhoneApprovalResponse {
  const PostV1AuthPhoneApprovalResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AuthPhoneApprovalResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1AuthPhoneApprovalResponseFromJson(json);

  final bool success;
  final String message;
  final Data24 data;

  Map<String, Object?> toJson() =>
      _$PostV1AuthPhoneApprovalResponseToJson(this);
}
