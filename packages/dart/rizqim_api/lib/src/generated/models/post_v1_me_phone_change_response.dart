// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data100.dart';

part 'post_v1_me_phone_change_response.g.dart';

@JsonSerializable()
class PostV1MePhoneChangeResponse {
  const PostV1MePhoneChangeResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MePhoneChangeResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1MePhoneChangeResponseFromJson(json);

  final bool success;
  final String message;
  final Data100 data;

  Map<String, Object?> toJson() => _$PostV1MePhoneChangeResponseToJson(this);
}
