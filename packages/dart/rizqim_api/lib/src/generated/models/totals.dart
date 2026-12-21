// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'totals.g.dart';

@JsonSerializable()
class Totals {
  const Totals({
    required this.visits,
    required this.signups,
    required this.customersOrdered,
    required this.orders,
    required this.revenue,
  });

  factory Totals.fromJson(Map<String, Object?> json) => _$TotalsFromJson(json);

  final int visits;
  final int signups;
  @JsonKey(name: 'customers_ordered')
  final int customersOrdered;
  final int orders;
  final String revenue;

  Map<String, Object?> toJson() => _$TotalsToJson(this);
}
