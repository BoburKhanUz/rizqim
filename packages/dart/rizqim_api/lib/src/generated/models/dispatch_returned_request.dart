// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'return_result.dart';

part 'dispatch_returned_request.g.dart';

/// POST /dispatch/deliveries/{uuid}/returned (7.3).
@JsonSerializable()
class DispatchReturnedRequest {
  const DispatchReturnedRequest({
    required this.result,
    this.note,
    this.version,
  });

  factory DispatchReturnedRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchReturnedRequestFromJson(json);

  /// received: the food is back; lost: it is not (K2: needs courier_cash.manage; 422 decision_not_allowed while the server keeps no courier's cash).
  ///
  /// | |.
  /// |---|.
  /// | `received` <br/> The store took it back |.
  /// | `lost` <br/> It did not come back: the courier owes its price (courier_cash.manage; K2) |.
  final ReturnResult result;

  /// Required with lost.
  final String? note;

  /// The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`.
  final int? version;

  Map<String, Object?> toJson() => _$DispatchReturnedRequestToJson(this);
}
