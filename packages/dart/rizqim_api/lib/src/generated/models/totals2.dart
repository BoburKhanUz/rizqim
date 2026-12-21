// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'totals2.g.dart';

@JsonSerializable()
class Totals2 {
  const Totals2({
    required this.signups,
    required this.customersOrdered,
    required this.orders,
    required this.revenue,
  });

  factory Totals2.fromJson(Map<String, Object?> json) =>
      _$Totals2FromJson(json);

  final int signups;
  @JsonKey(name: 'customers_ordered')
  final int customersOrdered;
  final int orders;
  final String revenue;

  Map<String, Object?> toJson() => _$Totals2ToJson(this);
}
