// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data191.dart';

part 'put_v1_owner_reports_daily_settings_response.g.dart';

@JsonSerializable()
class PutV1OwnerReportsDailySettingsResponse {
  const PutV1OwnerReportsDailySettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1OwnerReportsDailySettingsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1OwnerReportsDailySettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data191 data;

  Map<String, Object?> toJson() =>
      _$PutV1OwnerReportsDailySettingsResponseToJson(this);
}
