// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_release_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/release (7.3): take the order off its courier before the pickup.
@JsonSerializable()
class DispatchReleaseRequest {
  const DispatchReleaseRequest({this.version});

  factory DispatchReleaseRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchReleaseRequestFromJson(json);

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchReleaseRequestToJson(this);
}
