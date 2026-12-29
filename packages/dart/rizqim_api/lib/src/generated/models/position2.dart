// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'position2.g.dart';

@JsonSerializable()
class Position2 {
  const Position2({
    required this.lat,
    required this.lng,
    required this.ageS,
    required this.visibleS,
  });

  factory Position2.fromJson(Map<String, Object?> json) =>
      _$Position2FromJson(json);

  final num lat;
  final num lng;
  @JsonKey(name: 'age_s')
  final int ageS;
  @JsonKey(name: 'visible_s')
  final int visibleS;

  Map<String, Object?> toJson() => _$Position2ToJson(this);
}
