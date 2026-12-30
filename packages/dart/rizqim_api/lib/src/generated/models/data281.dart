// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'report_basis.dart';
import 'cohorts.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({
    required this.timezone,
    required this.months,
    required this.collecting,
    required this.computedAt,
    required this.basis,
    required this.cohorts,
  });

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final String timezone;
  final int months;
  final bool collecting;
  @JsonKey(name: 'computed_at')
  final String? computedAt;
  final ReportBasis basis;
  final List<Cohorts> cohorts;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
