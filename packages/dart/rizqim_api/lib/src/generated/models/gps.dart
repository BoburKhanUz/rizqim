// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'active.dart';
import 'idle.dart';
import 'paused.dart';

part 'gps.g.dart';

@JsonSerializable()
class Gps {
  const Gps({
    required this.active,
    required this.idle,
    required this.paused,
    required this.maxBatch,
    required this.maxAgeS,
  });

  factory Gps.fromJson(Map<String, Object?> json) => _$GpsFromJson(json);

  final Active active;
  final Idle? idle;
  final Paused paused;
  @JsonKey(name: 'max_batch')
  final int maxBatch;
  @JsonKey(name: 'max_age_s')
  final int maxAgeS;

  Map<String, Object?> toJson() => _$GpsToJson(this);
}
