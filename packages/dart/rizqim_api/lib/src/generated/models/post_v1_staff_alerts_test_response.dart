// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data552.dart';

part 'post_v1_staff_alerts_test_response.g.dart';

@JsonSerializable()
class PostV1StaffAlertsTestResponse {
  const PostV1StaffAlertsTestResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1StaffAlertsTestResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1StaffAlertsTestResponseFromJson(json);

  final bool success;
  final String message;
  final Data552 data;

  Map<String, Object?> toJson() => _$PostV1StaffAlertsTestResponseToJson(this);
}
