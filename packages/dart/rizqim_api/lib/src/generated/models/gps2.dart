// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'active2.dart';
import 'idle2.dart';
import 'paused2.dart';

part 'gps2.g.dart';

@JsonSerializable()
class Gps2 {
  const Gps2({
    required this.active,
    required this.idle,
    required this.paused,
    required this.maxBatch,
    required this.maxAgeS,
  });

  factory Gps2.fromJson(Map<String, Object?> json) => _$Gps2FromJson(json);

  final Active2 active;
  final Idle2? idle;
  final Paused2 paused;
  @JsonKey(name: 'max_batch')
  final int maxBatch;
  @JsonKey(name: 'max_age_s')
  final int maxAgeS;

  Map<String, Object?> toJson() => _$Gps2ToJson(this);
}
