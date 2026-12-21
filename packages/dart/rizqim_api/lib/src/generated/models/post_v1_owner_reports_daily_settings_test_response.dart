// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data193.dart';

part 'post_v1_owner_reports_daily_settings_test_response.g.dart';

@JsonSerializable()
class PostV1OwnerReportsDailySettingsTestResponse {
  const PostV1OwnerReportsDailySettingsTestResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerReportsDailySettingsTestResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerReportsDailySettingsTestResponseFromJson(json);

  final bool success;
  final String message;
  final Data193 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerReportsDailySettingsTestResponseToJson(this);
}
