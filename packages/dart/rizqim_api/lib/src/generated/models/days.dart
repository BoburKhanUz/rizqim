// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'days.g.dart';

@JsonSerializable()
class Days {
  const Days({
    required this.date,
    required this.deliveries,
    required this.amount,
  });

  factory Days.fromJson(Map<String, Object?> json) => _$DaysFromJson(json);

  final String date;
  final int deliveries;
  final String amount;

  Map<String, Object?> toJson() => _$DaysToJson(this);
}
