// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_sync_status.dart';
import 'courier_sync_reject_reason.dart';
import 'data67.dart';
import 'delivery2.dart';

part 'results2.g.dart';

@JsonSerializable()
class Results2 {
  const Results2({
    required this.opId,
    required this.status,
    required this.reason,
    required this.data,
    required this.delivery,
  });

  factory Results2.fromJson(Map<String, Object?> json) =>
      _$Results2FromJson(json);

  @JsonKey(name: 'op_id')
  final String opId;
  final CourierSyncStatus status;
  final CourierSyncRejectReason? reason;
  final Data67? data;
  final Delivery2? delivery;

  Map<String, Object?> toJson() => _$Results2ToJson(this);
}
