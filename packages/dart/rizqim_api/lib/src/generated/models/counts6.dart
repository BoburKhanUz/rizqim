// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'counts6.g.dart';

@JsonSerializable()
class Counts6 {
  const Counts6({
    required this.signups,
    required this.customersOrdered,
    required this.orders,
    required this.revenue,
  });

  factory Counts6.fromJson(Map<String, Object?> json) =>
      _$Counts6FromJson(json);

  final int signups;
  @JsonKey(name: 'customers_ordered')
  final int customersOrdered;
  final int orders;
  final String revenue;

  Map<String, Object?> toJson() => _$Counts6ToJson(this);
}
