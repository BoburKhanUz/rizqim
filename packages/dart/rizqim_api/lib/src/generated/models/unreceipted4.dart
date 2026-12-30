// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sales11.dart';
import 'refunds14.dart';

part 'unreceipted4.g.dart';

@JsonSerializable()
class Unreceipted4 {
  const Unreceipted4({required this.sales, required this.refunds});

  factory Unreceipted4.fromJson(Map<String, Object?> json) =>
      _$Unreceipted4FromJson(json);

  final Sales11 sales;
  final Refunds14 refunds;

  Map<String, Object?> toJson() => _$Unreceipted4ToJson(this);
}
