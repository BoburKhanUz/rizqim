// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'previous_week.g.dart';

@JsonSerializable()
class PreviousWeek {
  const PreviousWeek({
    required this.date,
    required this.received,
    required this.percent,
  });

  factory PreviousWeek.fromJson(Map<String, Object?> json) =>
      _$PreviousWeekFromJson(json);

  final String date;
  final String received;
  final int? percent;

  Map<String, Object?> toJson() => _$PreviousWeekToJson(this);
}
