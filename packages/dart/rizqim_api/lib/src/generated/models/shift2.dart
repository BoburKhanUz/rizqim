// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_shift_state.dart';
import 'courier_shift_end_reason.dart';

part 'shift2.g.dart';

@JsonSerializable()
class Shift2 {
  const Shift2({
    required this.uuid,
    required this.state,
    required this.startedAt,
    required this.endedAt,
    required this.endReason,
    required this.needsReassign,
    required this.thisDevice,
  });

  factory Shift2.fromJson(Map<String, Object?> json) => _$Shift2FromJson(json);

  final String uuid;
  final CourierShiftState state;
  @JsonKey(name: 'started_at')
  final String startedAt;
  @JsonKey(name: 'ended_at')
  final String? endedAt;
  @JsonKey(name: 'end_reason')
  final CourierShiftEndReason? endReason;
  @JsonKey(name: 'needs_reassign')
  final bool needsReassign;
  @JsonKey(name: 'this_device')
  final bool thisDevice;

  Map<String, Object?> toJson() => _$Shift2ToJson(this);
}
