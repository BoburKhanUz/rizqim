// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kitchen_ticket_kind.dart';
import 'order11.dart';

part 'requests2.g.dart';

@JsonSerializable()
class Requests2 {
  const Requests2({
    required this.requestId,
    required this.kind,
    required this.stationId,
    required this.printerId,
    required this.targetDevice,
    required this.targetName,
    required this.takenDevice,
    required this.takenName,
    required this.sourceKey,
    required this.requestedAt,
    required this.note,
    required this.orderLabel,
    required this.orderNote,
    required this.itemIds,
    required this.order,
  });

  factory Requests2.fromJson(Map<String, Object?> json) =>
      _$Requests2FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;
  final KitchenTicketKind kind;
  @JsonKey(name: 'station_id')
  final int? stationId;
  @JsonKey(name: 'printer_id')
  final int? printerId;
  @JsonKey(name: 'target_device')
  final String? targetDevice;
  @JsonKey(name: 'target_name')
  final String? targetName;
  @JsonKey(name: 'taken_device')
  final String? takenDevice;
  @JsonKey(name: 'taken_name')
  final String? takenName;
  @JsonKey(name: 'source_key')
  final String? sourceKey;
  @JsonKey(name: 'requested_at')
  final String requestedAt;
  final String? note;
  @JsonKey(name: 'order_label')
  final String? orderLabel;
  @JsonKey(name: 'order_note')
  final String? orderNote;
  @JsonKey(name: 'item_ids')
  final List<int> itemIds;
  final Order11 order;

  Map<String, Object?> toJson() => _$Requests2ToJson(this);
}
