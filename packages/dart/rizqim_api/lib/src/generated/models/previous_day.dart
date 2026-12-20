// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'previous_day.g.dart';

@JsonSerializable()
class PreviousDay {
  const PreviousDay({
    required this.date,
    required this.received,
    required this.percent,
  });

  factory PreviousDay.fromJson(Map<String, Object?> json) =>
      _$PreviousDayFromJson(json);

  final String date;
  final String received;
  final int? percent;

  Map<String, Object?> toJson() => _$PreviousDayToJson(this);
}
