// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data399.dart';

part 'delete_v1_partner_alert_settings_sms_phones_n_response.g.dart';

@JsonSerializable()
class DeleteV1PartnerAlertSettingsSmsPhonesNResponse {
  const DeleteV1PartnerAlertSettingsSmsPhonesNResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1PartnerAlertSettingsSmsPhonesNResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1PartnerAlertSettingsSmsPhonesNResponseFromJson(json);

  final bool success;
  final String message;
  final Data399 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1PartnerAlertSettingsSmsPhonesNResponseToJson(this);
}
