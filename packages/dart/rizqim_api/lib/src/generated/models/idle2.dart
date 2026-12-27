// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'idle2.g.dart';

@JsonSerializable()
class Idle2 {
  const Idle2({
    required this.sampleS,
    required this.minDistanceM,
    required this.uploadS,
  });

  factory Idle2.fromJson(Map<String, Object?> json) => _$Idle2FromJson(json);

  @JsonKey(name: 'sample_s')
  final int sampleS;
  @JsonKey(name: 'min_distance_m')
  final int minDistanceM;
  @JsonKey(name: 'upload_s')
  final int uploadS;

  Map<String, Object?> toJson() => _$Idle2ToJson(this);
}
