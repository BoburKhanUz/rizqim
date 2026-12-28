// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_decline_request_reason.dart';

part 'courier_decline_request.g.dart';

/// POST /courier/deliveries/{uuid}/decline (7.2).
@JsonSerializable()
class CourierDeclineRequest {
  const CourierDeclineRequest({required this.reason, this.note});

  factory CourierDeclineRequest.fromJson(Map<String, Object?> json) =>
      _$CourierDeclineRequestFromJson(json);

  /// One of `settings.decline_reasons` of GET /courier/me.
  final CourierDeclineRequestReason reason;

  /// Required with other.
  final String? note;

  Map<String, Object?> toJson() => _$CourierDeclineRequestToJson(this);
}
