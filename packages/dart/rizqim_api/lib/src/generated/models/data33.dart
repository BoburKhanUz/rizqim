// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier2.dart';
import 'position.dart';

part 'data33.g.dart';

@JsonSerializable()
class Data33 {
  const Data33({
    required this.courier,
    required this.onShift,
    required this.online,
    required this.needsReassign,
    required this.activeDeliveries,
    required this.lastSeenS,
    required this.position,
  });

  factory Data33.fromJson(Map<String, Object?> json) => _$Data33FromJson(json);

  final Courier2 courier;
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

  Map<String, Object?> toJson() => _$Data33ToJson(this);
}
