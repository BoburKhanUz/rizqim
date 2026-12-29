// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data349.dart';

part 'post_v1_partner_alert_settings_sms_phones_confirm_response.g.dart';

@JsonSerializable()
class PostV1PartnerAlertSettingsSmsPhonesConfirmResponse {
  const PostV1PartnerAlertSettingsSmsPhonesConfirmResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PartnerAlertSettingsSmsPhonesConfirmResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PartnerAlertSettingsSmsPhonesConfirmResponseFromJson(json);

  final bool success;
  final String message;
  final Data349 data;

  Map<String, Object?> toJson() =>
      _$PostV1PartnerAlertSettingsSmsPhonesConfirmResponseToJson(this);
}
