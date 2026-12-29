// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'offline31.dart';
import 'complimentary2.dart';

part 'discounts2.g.dart';

@JsonSerializable()
class Discounts2 {
  const Discounts2({
    required this.count,
    required this.amount,
    this.offline,
    this.complimentary,
  });

  factory Discounts2.fromJson(Map<String, Object?> json) =>
      _$Discounts2FromJson(json);

  final int count;
  final String amount;
  final Offline31? offline;
  final Complimentary2? complimentary;

  Map<String, Object?> toJson() => _$Discounts2ToJson(this);
}
