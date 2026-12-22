// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data201.dart';

part 'get_v1_owner_reports_daily_settings_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsDailySettingsResponse {
  const GetV1OwnerReportsDailySettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsDailySettingsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerReportsDailySettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data201 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsDailySettingsResponseToJson(this);
}
