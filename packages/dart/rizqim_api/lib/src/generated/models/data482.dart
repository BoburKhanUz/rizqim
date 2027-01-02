// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order15.dart';
import 'bills3.dart';
import 'refunds6.dart';

part 'data482.g.dart';

@JsonSerializable()
class Data482 {
  const Data482({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data482.fromJson(Map<String, Object?> json) =>
      _$Data482FromJson(json);

  final Order15 order;
  final List<Bills3> bills;
  final List<Refunds6> refunds;

  Map<String, Object?> toJson() => _$Data482ToJson(this);
}
