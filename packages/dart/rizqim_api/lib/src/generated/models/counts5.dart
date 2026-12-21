// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'counts5.g.dart';

@JsonSerializable()
class Counts5 {
  const Counts5({
    required this.signups,
    required this.customersOrdered,
    required this.orders,
    required this.revenue,
  });

  factory Counts5.fromJson(Map<String, Object?> json) =>
      _$Counts5FromJson(json);

  final int signups;
  @JsonKey(name: 'customers_ordered')
  final int customersOrdered;
  final int orders;
  final String revenue;

  Map<String, Object?> toJson() => _$Counts5ToJson(this);
}
