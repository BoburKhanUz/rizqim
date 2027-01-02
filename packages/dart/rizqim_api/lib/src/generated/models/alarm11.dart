// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm11.g.dart';

@JsonSerializable()
class Alarm11 {
  const Alarm11({
    required this.answeredCount,
    required this.missedCount,
    required this.medianSeconds,
  });

  factory Alarm11.fromJson(Map<String, Object?> json) =>
      _$Alarm11FromJson(json);

  @JsonKey(name: 'answered_count')
  final int answeredCount;
  @JsonKey(name: 'missed_count')
  final int missedCount;
  @JsonKey(name: 'median_seconds')
  final int? medianSeconds;

  Map<String, Object?> toJson() => _$Alarm11ToJson(this);
}
