// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'dispatch_resolve_failure_request_cancel_reason.dart';
import 'failure_decision.dart';

part 'dispatch_resolve_failure_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/resolve-failure (7.3).
@JsonSerializable()
class DispatchResolveFailureRequest {
  const DispatchResolveFailureRequest({
    required this.decision,
    this.cancelReason,
    this.version,
  });

  factory DispatchResolveFailureRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchResolveFailureRequestFromJson(json);

  /// retry: send the courier again (409 `already_returned` once the food is back at the store); cancel: cancel the order (needs orders.cancel).
  ///
  /// | |.
  /// |---|.
  /// | `retry` <br/> Send the courier again: back to picked_up |.
  /// | `cancel` <br/> Cancel the order (orders.cancel); the food comes back to the store |.
  final FailureDecision decision;

  /// With cancel only: one of the delivery_failed_* reasons. Left out: the one that matches the delivery's fail reason.
  @JsonKey(name: 'cancel_reason')
  final DispatchResolveFailureRequestCancelReason? cancelReason;

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchResolveFailureRequestToJson(this);
}
