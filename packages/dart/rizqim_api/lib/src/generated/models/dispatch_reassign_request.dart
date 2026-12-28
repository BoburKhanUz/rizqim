// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_reassign_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/reassign (7.3).
@JsonSerializable()
class DispatchReassignRequest {
  const DispatchReassignRequest({required this.courierId, this.version});

  factory DispatchReassignRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchReassignRequestFromJson(json);

  /// The new courier: a member of the store's staff who may deliver.
  @JsonKey(name: 'courier_id')
  final int courierId;

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchReassignRequestToJson(this);
}
