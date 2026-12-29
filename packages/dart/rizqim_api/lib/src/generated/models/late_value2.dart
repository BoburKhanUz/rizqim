// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items79.dart';

part 'late_value2.g.dart';

@JsonSerializable()
class LateValue2 {
  const LateValue2({required this.count, required this.amount, this.items});

  factory LateValue2.fromJson(Map<String, Object?> json) =>
      _$LateValue2FromJson(json);

  final int count;
  final String amount;
  final List<Items79>? items;

  Map<String, Object?> toJson() => _$LateValue2ToJson(this);
}
