// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'offline32.dart';
import 'complimentary3.dart';

part 'discounts3.g.dart';

@JsonSerializable()
class Discounts3 {
  const Discounts3({
    required this.count,
    required this.amount,
    this.offline,
    this.complimentary,
  });

  factory Discounts3.fromJson(Map<String, Object?> json) =>
      _$Discounts3FromJson(json);

  final int count;
  final String amount;
  final Offline32? offline;
  final Complimentary3? complimentary;

  Map<String, Object?> toJson() => _$Discounts3ToJson(this);
}
