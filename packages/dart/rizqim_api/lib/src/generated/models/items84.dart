// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items84.g.dart';

@JsonSerializable()
class Items84 {
  const Items84({
    required this.number,
    required this.saleDate,
    required this.amount,
    required this.method,
  });

  factory Items84.fromJson(Map<String, Object?> json) =>
      _$Items84FromJson(json);

  final String? number;
  @JsonKey(name: 'sale_date')
  final String? saleDate;
  final String amount;
  final String method;

  Map<String, Object?> toJson() => _$Items84ToJson(this);
}
