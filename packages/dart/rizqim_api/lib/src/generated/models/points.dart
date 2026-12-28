// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'points.g.dart';

@JsonSerializable()
class Points {
  const Points({
    required this.t,
    required this.lat,
    required this.lng,
    required this.acc,
    this.spd,
    this.hdg,
    this.bat,
    this.mock,
  });

  factory Points.fromJson(Map<String, Object?> json) => _$PointsFromJson(json);

  /// When the phone was there, by the same clock as `sent_at`.
  final DateTime t;
  final num lat;
  final num lng;

  /// Accuracy, metres (the radius of 68%).
  final num acc;

  /// Speed, metres a second.
  final num? spd;

  /// Heading, degrees from the north.
  final num? hdg;

  /// Battery, per cent.
  final int? bat;

  /// true: the phone says the point comes from a mock provider (Location.isMock).
  final bool? mock;

  Map<String, Object?> toJson() => _$PointsToJson(this);
}
