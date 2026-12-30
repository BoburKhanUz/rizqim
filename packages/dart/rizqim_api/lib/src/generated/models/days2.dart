// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'days2.g.dart';

@JsonSerializable()
class Days2 {
  const Days2({
    required this.date,
    required this.deliveries,
    required this.amount,
  });

  factory Days2.fromJson(Map<String, Object?> json) => _$Days2FromJson(json);

  final String date;
  final int deliveries;
  final String amount;

  Map<String, Object?> toJson() => _$Days2ToJson(this);
}
