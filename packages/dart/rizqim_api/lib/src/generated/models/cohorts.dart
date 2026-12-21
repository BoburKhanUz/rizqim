// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cohorts.g.dart';

@JsonSerializable()
class Cohorts {
  const Cohorts({
    required this.cohort,
    required this.customers,
    required this.retention,
    required this.orders,
    required this.revenue,
    required this.ltv,
  });

  factory Cohorts.fromJson(Map<String, Object?> json) =>
      _$CohortsFromJson(json);

  final String cohort;
  final int customers;
  final List<String?> retention;
  final List<int?> orders;
  final List<String?> revenue;
  final List<String?> ltv;

  Map<String, Object?> toJson() => _$CohortsToJson(this);
}
