// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alert_device_request.g.dart';

/// The body of POST /staff/alerts/{id}/mute and POST /staff/alerts/test/confirm: the phone it is about.
@JsonSerializable()
class AlertDeviceRequest {
  const AlertDeviceRequest({required this.deviceUuid});

  factory AlertDeviceRequest.fromJson(Map<String, Object?> json) =>
      _$AlertDeviceRequestFromJson(json);

  /// The caller's own phone (the device the app was given when the person signed in).
  @JsonKey(name: 'device_uuid')
  final String deviceUuid;

  Map<String, Object?> toJson() => _$AlertDeviceRequestToJson(this);
}
