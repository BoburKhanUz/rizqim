// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sales5.dart';
import 'refunds10.dart';

part 'unreceipted2.g.dart';

@JsonSerializable()
class Unreceipted2 {
  const Unreceipted2({required this.sales, required this.refunds});

  factory Unreceipted2.fromJson(Map<String, Object?> json) =>
      _$Unreceipted2FromJson(json);

  final Sales5 sales;
  final Refunds10 refunds;

  Map<String, Object?> toJson() => _$Unreceipted2ToJson(this);
}
