// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tracking_state.dart';
import 'courier9.dart';
import 'position2.dart';
import 'pickup8.dart';

part 'data108.g.dart';

@JsonSerializable()
class Data108 {
  const Data108({
    required this.state,
    required this.courier,
    required this.position,
    required this.pickup,
    required this.etaMinutes,
    required this.nextPollS,
  });

  factory Data108.fromJson(Map<String, Object?> json) =>
      _$Data108FromJson(json);

  final TrackingState state;
  final Courier9? courier;
  final Position2? position;
  final Pickup8? pickup;
  @JsonKey(name: 'eta_minutes')
  final int? etaMinutes;
  @JsonKey(name: 'next_poll_s')
  final int nextPollS;

  Map<String, Object?> toJson() => _$Data108ToJson(this);
}
