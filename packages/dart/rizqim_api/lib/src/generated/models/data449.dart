// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order14.dart';
import 'bills3.dart';
import 'refunds6.dart';

part 'data449.g.dart';

@JsonSerializable()
class Data449 {
  const Data449({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data449.fromJson(Map<String, Object?> json) =>
      _$Data449FromJson(json);

  final Order14 order;
  final List<Bills3> bills;
  final List<Refunds6> refunds;

  Map<String, Object?> toJson() => _$Data449ToJson(this);
}
