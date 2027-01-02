// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_sync_status.dart';
import 'courier_sync_reject_reason.dart';
import 'data26.dart';
import 'delivery.dart';

part 'results.g.dart';

@JsonSerializable()
class Results {
  const Results({
    required this.opId,
    required this.status,
    required this.reason,
    required this.data,
    required this.delivery,
  });

  factory Results.fromJson(Map<String, Object?> json) =>
      _$ResultsFromJson(json);

  @JsonKey(name: 'op_id')
  final String opId;
  final CourierSyncStatus status;
  final CourierSyncRejectReason? reason;
  final Data26? data;
  final Delivery? delivery;

  Map<String, Object?> toJson() => _$ResultsToJson(this);
}
