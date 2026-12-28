// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'courier_shift_start_request.g.dart';

/// POST /courier/shift/start (7.2).
@JsonSerializable()
class CourierShiftStartRequest {
  const CourierShiftStartRequest({
    required this.deviceUuid,
    this.takeover,
    this.notificationsEnabled,
    this.locationEnabled,
    this.lat,
    this.lng,
  });

  factory CourierShiftStartRequest.fromJson(Map<String, Object?> json) =>
      _$CourierShiftStartRequestFromJson(json);

  /// The installation's id (the device registered with POST /devices/register, app `courier`).
  @JsonKey(name: 'device_uuid')
  final String deviceUuid;

  /// true: move a shift that is open on another device to this one (after a 409 shift_on_other_device).
  final bool? takeover;

  /// Whether the offers' notification channel is on in the phone. Left out = unknown, never refused; an.
  /// explicit false in a store that offers deliveries (offer_mode = offer) is 422 `notifications_required`.
  @JsonKey(name: 'notifications_enabled')
  final bool? notificationsEnabled;

  /// K3: whether the app can track: the exact location permission, and location switched on. Left out = unknown,.
  /// never refused; an explicit false in a tracked store that requires it is 422 `tracking_required`.
  @JsonKey(name: 'location_enabled')
  final bool? locationEnabled;

  /// Where the shift starts; never stored.
  final num? lat;
  final num? lng;

  Map<String, Object?> toJson() => _$CourierShiftStartRequestToJson(this);
}
