// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order14.dart';
import 'bills3.dart';
import 'refunds6.dart';

part 'data450.g.dart';

@JsonSerializable()
class Data450 {
  const Data450({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data450.fromJson(Map<String, Object?> json) =>
      _$Data450FromJson(json);

  final Order14 order;
  final List<Bills3> bills;
  final List<Refunds6> refunds;

  Map<String, Object?> toJson() => _$Data450ToJson(this);
}
