// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm.g.dart';

@JsonSerializable()
class Alarm {
  const Alarm({
    required this.answeredCount,
    required this.missedCount,
    required this.medianSeconds,
  });

  factory Alarm.fromJson(Map<String, Object?> json) => _$AlarmFromJson(json);

  @JsonKey(name: 'answered_count')
  final int answeredCount;
  @JsonKey(name: 'missed_count')
  final int missedCount;
  @JsonKey(name: 'median_seconds')
  final int? medianSeconds;

  Map<String, Object?> toJson() => _$AlarmToJson(this);
}
