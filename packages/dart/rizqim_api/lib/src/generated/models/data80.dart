// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tracking_state.dart';
import 'courier8.dart';
import 'position2.dart';
import 'pickup5.dart';

part 'data80.g.dart';

@JsonSerializable()
class Data80 {
  const Data80({
    required this.state,
    required this.courier,
    required this.position,
    required this.pickup,
    required this.etaMinutes,
    required this.nextPollS,
  });

  factory Data80.fromJson(Map<String, Object?> json) => _$Data80FromJson(json);

  final TrackingState state;
  final Courier8? courier;
  final Position2? position;
  final Pickup5? pickup;
  @JsonKey(name: 'eta_minutes')
  final int? etaMinutes;
  @JsonKey(name: 'next_poll_s')
  final int nextPollS;

  Map<String, Object?> toJson() => _$Data80ToJson(this);
}
