// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sales2.dart';
import 'refunds8.dart';

part 'unreceipted.g.dart';

@JsonSerializable()
class Unreceipted {
  const Unreceipted({required this.sales, required this.refunds});

  factory Unreceipted.fromJson(Map<String, Object?> json) =>
      _$UnreceiptedFromJson(json);

  final Sales2 sales;
  final Refunds8 refunds;

  Map<String, Object?> toJson() => _$UnreceiptedToJson(this);
}
