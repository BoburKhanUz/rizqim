// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sales14.dart';
import 'refunds16.dart';

part 'unreceipted5.g.dart';

@JsonSerializable()
class Unreceipted5 {
  const Unreceipted5({required this.sales, required this.refunds});

  factory Unreceipted5.fromJson(Map<String, Object?> json) =>
      _$Unreceipted5FromJson(json);

  final Sales14 sales;
  final Refunds16 refunds;

  Map<String, Object?> toJson() => _$Unreceipted5ToJson(this);
}
