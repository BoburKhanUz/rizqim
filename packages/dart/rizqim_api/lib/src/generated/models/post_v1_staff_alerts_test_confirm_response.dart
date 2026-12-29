// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data520.dart';

part 'post_v1_staff_alerts_test_confirm_response.g.dart';

@JsonSerializable()
class PostV1StaffAlertsTestConfirmResponse {
  const PostV1StaffAlertsTestConfirmResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1StaffAlertsTestConfirmResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1StaffAlertsTestConfirmResponseFromJson(json);

  final bool success;
  final String message;
  final Data520 data;

  Map<String, Object?> toJson() =>
      _$PostV1StaffAlertsTestConfirmResponseToJson(this);
}
