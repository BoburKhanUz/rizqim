// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paused.g.dart';

@JsonSerializable()
class Paused {
  const Paused({required this.sampleS, required this.heartbeatS});

  factory Paused.fromJson(Map<String, Object?> json) => _$PausedFromJson(json);

  @JsonKey(name: 'sample_s')
  final int sampleS;
  @JsonKey(name: 'heartbeat_s')
  final int heartbeatS;

  Map<String, Object?> toJson() => _$PausedToJson(this);
}
