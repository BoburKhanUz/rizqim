// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items85.dart';

part 'late_value5.g.dart';

@JsonSerializable()
class LateValue5 {
  const LateValue5({required this.count, required this.amount, this.items});

  factory LateValue5.fromJson(Map<String, Object?> json) =>
      _$LateValue5FromJson(json);

  final int count;
  final String amount;
  final List<Items85>? items;

  Map<String, Object?> toJson() => _$LateValue5ToJson(this);
}
