// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items82.dart';

part 'late_value3.g.dart';

@JsonSerializable()
class LateValue3 {
  const LateValue3({required this.count, required this.amount, this.items});

  factory LateValue3.fromJson(Map<String, Object?> json) =>
      _$LateValue3FromJson(json);

  final int count;
  final String amount;
  final List<Items82>? items;

  Map<String, Object?> toJson() => _$LateValue3ToJson(this);
}
