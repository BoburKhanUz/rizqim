// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'months.g.dart';

@JsonSerializable()
class Months {
  const Months({
    required this.month,
    required this.newValue,
    required this.returning,
    required this.active,
    required this.returned30d,
    required this.complete,
  });

  factory Months.fromJson(Map<String, Object?> json) => _$MonthsFromJson(json);

  final String month;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final int? newValue;
  final int? returning;
  final int active;
  @JsonKey(name: 'returned_30d')
  final String? returned30d;
  final bool complete;

  Map<String, Object?> toJson() => _$MonthsToJson(this);
}
