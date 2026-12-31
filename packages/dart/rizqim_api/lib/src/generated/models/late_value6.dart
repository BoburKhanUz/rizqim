// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items98.dart';

part 'late_value6.g.dart';

@JsonSerializable()
class LateValue6 {
  const LateValue6({required this.count, required this.amount, this.items});

  factory LateValue6.fromJson(Map<String, Object?> json) =>
      _$LateValue6FromJson(json);

  final int count;
  final String amount;
  final List<Items98>? items;

  Map<String, Object?> toJson() => _$LateValue6ToJson(this);
}
