// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items83.g.dart';

@JsonSerializable()
class Items83 {
  const Items83({
    required this.number,
    required this.saleDate,
    required this.amount,
    required this.method,
  });

  factory Items83.fromJson(Map<String, Object?> json) =>
      _$Items83FromJson(json);

  final String? number;
  @JsonKey(name: 'sale_date')
  final String? saleDate;
  final String amount;
  final String method;

  Map<String, Object?> toJson() => _$Items83ToJson(this);
}
