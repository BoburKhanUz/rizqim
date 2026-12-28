// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data341.dart';

part 'put_v1_partner_alert_settings_response.g.dart';

@JsonSerializable()
class PutV1PartnerAlertSettingsResponse {
  const PutV1PartnerAlertSettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1PartnerAlertSettingsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1PartnerAlertSettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data341 data;

  Map<String, Object?> toJson() =>
      _$PutV1PartnerAlertSettingsResponseToJson(this);
}
