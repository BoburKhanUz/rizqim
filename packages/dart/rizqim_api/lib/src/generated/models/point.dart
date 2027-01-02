// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'point.g.dart';

@JsonSerializable()
class Point {
  const Point({
    this.lat,
    this.lng,
    this.seenLat,
    this.seenLng,
    this.seenAccuracyM,
  });

  factory Point.fromJson(Map<String, Object?> json) => _$PointFromJson(json);

  final num? lat;
  final num? lng;

  /// Where the phone itself was, when it said so
  @JsonKey(name: 'seen_lat')
  final num? seenLat;
  @JsonKey(name: 'seen_lng')
  final num? seenLng;
  @JsonKey(name: 'seen_accuracy_m')
  final int? seenAccuracyM;

  Map<String, Object?> toJson() => _$PointToJson(this);
}
