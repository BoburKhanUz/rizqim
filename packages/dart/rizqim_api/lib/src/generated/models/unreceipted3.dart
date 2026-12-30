// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sales8.dart';
import 'refunds12.dart';

part 'unreceipted3.g.dart';

@JsonSerializable()
class Unreceipted3 {
  const Unreceipted3({required this.sales, required this.refunds});

  factory Unreceipted3.fromJson(Map<String, Object?> json) =>
      _$Unreceipted3FromJson(json);

  final Sales8 sales;
  final Refunds12 refunds;

  Map<String, Object?> toJson() => _$Unreceipted3ToJson(this);
}
