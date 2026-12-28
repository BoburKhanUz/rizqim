// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_override_confirm_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/override-confirm (7.3): hand over without the customer's code.
@JsonSerializable()
class DispatchOverrideConfirmRequest {
  const DispatchOverrideConfirmRequest({required this.reason, this.version});

  factory DispatchOverrideConfirmRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchOverrideConfirmRequestFromJson(json);

  /// Why (audited).
  final String reason;

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchOverrideConfirmRequestToJson(this);
}
