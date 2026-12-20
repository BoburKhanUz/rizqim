// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'previous_day.dart';
import 'previous_week.dart';

part 'compare.g.dart';

@JsonSerializable()
class Compare {
  const Compare({required this.previousDay, required this.previousWeek});

  factory Compare.fromJson(Map<String, Object?> json) =>
      _$CompareFromJson(json);

  @JsonKey(name: 'previous_day')
  final PreviousDay previousDay;
  @JsonKey(name: 'previous_week')
  final PreviousWeek previousWeek;

  Map<String, Object?> toJson() => _$CompareToJson(this);
}
