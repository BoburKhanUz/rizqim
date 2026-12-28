// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'update_alert_settings_request.g.dart';

/// PUT /partner/alert-settings.
@JsonSerializable()
class UpdateAlertSettingsRequest {
  const UpdateAlertSettingsRequest({
    required this.branchId,
    required this.smsEnabled,
  });

  factory UpdateAlertSettingsRequest.fromJson(Map<String, Object?> json) =>
      _$UpdateAlertSettingsRequestFromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;

  /// `false`: no SMS of this branch's alarm to anybody, the owner and the managers included.
  @JsonKey(name: 'sms_enabled')
  final bool smsEnabled;

  Map<String, Object?> toJson() => _$UpdateAlertSettingsRequestToJson(this);
}
