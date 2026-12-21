// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'weekdays.g.dart';

@JsonSerializable()
class Weekdays {
  const Weekdays({
    required this.weekday,
    required this.label,
    required this.days,
    required this.orders,
    required this.delivered,
    required this.revenue,
  });

  factory Weekdays.fromJson(Map<String, Object?> json) =>
      _$WeekdaysFromJson(json);

  final int weekday;
  final String label;
  final int days;
  final int orders;
  final int delivered;
  final String revenue;

  Map<String, Object?> toJson() => _$WeekdaysToJson(this);
}
