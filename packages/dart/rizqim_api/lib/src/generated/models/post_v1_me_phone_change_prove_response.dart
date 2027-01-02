// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data102.dart';

part 'post_v1_me_phone_change_prove_response.g.dart';

@JsonSerializable()
class PostV1MePhoneChangeProveResponse {
  const PostV1MePhoneChangeProveResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MePhoneChangeProveResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1MePhoneChangeProveResponseFromJson(json);

  final bool success;
  final String message;
  final Data102 data;

  Map<String, Object?> toJson() =>
      _$PostV1MePhoneChangeProveResponseToJson(this);
}
