// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data26.dart';

part 'post_v1_auth_phone_claim_response.g.dart';

@JsonSerializable()
class PostV1AuthPhoneClaimResponse {
  const PostV1AuthPhoneClaimResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AuthPhoneClaimResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1AuthPhoneClaimResponseFromJson(json);

  final bool success;
  final String message;
  final Data26 data;

  Map<String, Object?> toJson() => _$PostV1AuthPhoneClaimResponseToJson(this);
}
