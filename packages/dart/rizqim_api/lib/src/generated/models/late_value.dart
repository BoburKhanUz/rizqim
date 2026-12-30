// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items18.dart';

part 'late_value.g.dart';

@JsonSerializable()
class LateValue {
  const LateValue({
    required this.count,
    required this.amount,
    required this.items,
  });

  factory LateValue.fromJson(Map<String, Object?> json) =>
      _$LateValueFromJson(json);

  final int count;
  final String amount;
  final List<Items18> items;

  Map<String, Object?> toJson() => _$LateValueToJson(this);
}
