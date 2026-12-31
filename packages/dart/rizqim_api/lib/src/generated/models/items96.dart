// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items96.g.dart';

@JsonSerializable()
class Items96 {
  const Items96({
    required this.number,
    required this.saleDate,
    required this.amount,
    required this.method,
  });

  factory Items96.fromJson(Map<String, Object?> json) =>
      _$Items96FromJson(json);

  final String? number;
  @JsonKey(name: 'sale_date')
  final String? saleDate;
  final String amount;
  final String method;

  Map<String, Object?> toJson() => _$Items96ToJson(this);
}
