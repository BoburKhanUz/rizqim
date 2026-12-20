// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_reports_daily_settings_test_request_body.g.dart';

@JsonSerializable()
class V1OwnerReportsDailySettingsTestRequestBody {
  const V1OwnerReportsDailySettingsTestRequestBody({this.date});

  factory V1OwnerReportsDailySettingsTestRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerReportsDailySettingsTestRequestBodyFromJson(json);

  final DateTime? date;

  Map<String, Object?> toJson() =>
      _$V1OwnerReportsDailySettingsTestRequestBodyToJson(this);
}
