// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data101.dart';

part 'post_v1_me_phone_change_finish_response.g.dart';

@JsonSerializable()
class PostV1MePhoneChangeFinishResponse {
  const PostV1MePhoneChangeFinishResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MePhoneChangeFinishResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1MePhoneChangeFinishResponseFromJson(json);

  final bool success;
  final String message;
  final Data101 data;

  Map<String, Object?> toJson() =>
      _$PostV1MePhoneChangeFinishResponseToJson(this);
}
