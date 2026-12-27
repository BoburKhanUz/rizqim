// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'offline32.dart';
import 'complimentary5.dart';

part 'discounts6.g.dart';

@JsonSerializable()
class Discounts6 {
  const Discounts6({
    required this.count,
    required this.amount,
    this.offline,
    this.complimentary,
  });

  factory Discounts6.fromJson(Map<String, Object?> json) =>
      _$Discounts6FromJson(json);

  final int count;
  final String amount;
  final Offline32? offline;
  final Complimentary5? complimentary;

  Map<String, Object?> toJson() => _$Discounts6ToJson(this);
}
