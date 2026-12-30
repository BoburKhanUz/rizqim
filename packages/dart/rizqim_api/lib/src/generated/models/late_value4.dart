// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items84.dart';

part 'late_value4.g.dart';

@JsonSerializable()
class LateValue4 {
  const LateValue4({required this.count, required this.amount, this.items});

  factory LateValue4.fromJson(Map<String, Object?> json) =>
      _$LateValue4FromJson(json);

  final int count;
  final String amount;
  final List<Items84>? items;

  Map<String, Object?> toJson() => _$LateValue4ToJson(this);
}
