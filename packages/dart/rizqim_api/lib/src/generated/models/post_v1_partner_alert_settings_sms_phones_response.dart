// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data397.dart';

part 'post_v1_partner_alert_settings_sms_phones_response.g.dart';

@JsonSerializable()
class PostV1PartnerAlertSettingsSmsPhonesResponse {
  const PostV1PartnerAlertSettingsSmsPhonesResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PartnerAlertSettingsSmsPhonesResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PartnerAlertSettingsSmsPhonesResponseFromJson(json);

  final bool success;
  final String message;
  final Data397 data;

  Map<String, Object?> toJson() =>
      _$PostV1PartnerAlertSettingsSmsPhonesResponseToJson(this);
}
