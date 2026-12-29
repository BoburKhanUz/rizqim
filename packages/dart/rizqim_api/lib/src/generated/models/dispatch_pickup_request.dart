// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_pickup_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/pickup (7.3): staff mark the order picked up for the courier.
@JsonSerializable()
class DispatchPickupRequest {
  const DispatchPickupRequest({this.overrideLimit, this.version});

  factory DispatchPickupRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchPickupRequestFromJson(json);

  /// K2: hand the order over although the courier is above the cash limit (needs courier_cash.manage). Ignored while the server keeps no courier's cash.
  @JsonKey(name: 'override_limit')
  final bool? overrideLimit;

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchPickupRequestToJson(this);
}
