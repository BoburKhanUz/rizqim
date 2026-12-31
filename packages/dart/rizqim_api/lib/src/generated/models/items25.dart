// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items25.g.dart';

@JsonSerializable()
class Items25 {
  const Items25({
    required this.number,
    required this.saleDate,
    required this.amount,
    required this.method,
  });

  factory Items25.fromJson(Map<String, Object?> json) =>
      _$Items25FromJson(json);

  final String? number;
  @JsonKey(name: 'sale_date')
  final String? saleDate;
  final String amount;
  final String method;

  Map<String, Object?> toJson() => _$Items25ToJson(this);
}
