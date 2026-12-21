// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'previous_period.g.dart';

@JsonSerializable()
class PreviousPeriod {
  const PreviousPeriod({
    required this.from,
    required this.to,
    required this.days,
    required this.timezone,
    required this.basis,
  });

  factory PreviousPeriod.fromJson(Map<String, Object?> json) =>
      _$PreviousPeriodFromJson(json);

  final String from;
  final String to;
  final int days;
  final String timezone;
  final String basis;

  Map<String, Object?> toJson() => _$PreviousPeriodToJson(this);
}
