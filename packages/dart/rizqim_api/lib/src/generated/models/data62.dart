// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier3.dart';
import 'position.dart';

part 'data62.g.dart';

@JsonSerializable()
class Data62 {
  const Data62({
    required this.courier,
    required this.onShift,
    required this.online,
    required this.needsReassign,
    required this.activeDeliveries,
    required this.lastSeenS,
    required this.position,
    this.mockLocation,
    this.overHours,
    this.cashBalance,
  });

  factory Data62.fromJson(Map<String, Object?> json) => _$Data62FromJson(json);

  final Courier3 courier;
  @JsonKey(name: 'on_shift')
  final bool onShift;
  final bool online;
  @JsonKey(name: 'needs_reassign')
  final bool needsReassign;
  @JsonKey(name: 'active_deliveries')
  final int activeDeliveries;
  @JsonKey(name: 'last_seen_s')
  final int? lastSeenS;
  final Position? position;
  @JsonKey(name: 'mock_location')
  final bool? mockLocation;
  @JsonKey(name: 'over_hours')
  final int? overHours;
  @JsonKey(name: 'cash_balance')
  final String? cashBalance;

  Map<String, Object?> toJson() => _$Data62ToJson(this);
}
