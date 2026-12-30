// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data351.dart';

part 'get_v1_partner_alert_settings_response.g.dart';

@JsonSerializable()
class GetV1PartnerAlertSettingsResponse {
  const GetV1PartnerAlertSettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PartnerAlertSettingsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1PartnerAlertSettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data351 data;

  Map<String, Object?> toJson() =>
      _$GetV1PartnerAlertSettingsResponseToJson(this);
}
