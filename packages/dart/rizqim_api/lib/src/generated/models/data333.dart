// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order11.dart';
import 'bills3.dart';
import 'refunds5.dart';

part 'data333.g.dart';

@JsonSerializable()
class Data333 {
  const Data333({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data333.fromJson(Map<String, Object?> json) =>
      _$Data333FromJson(json);

  final Order11 order;
  final List<Bills3> bills;
  final List<Refunds5> refunds;

  Map<String, Object?> toJson() => _$Data333ToJson(this);
}
