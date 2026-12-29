// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order13.dart';
import 'bills2.dart';
import 'refunds4.dart';

part 'data447.g.dart';

@JsonSerializable()
class Data447 {
  const Data447({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data447.fromJson(Map<String, Object?> json) =>
      _$Data447FromJson(json);

  final Order13 order;
  final List<Bills2> bills;
  final List<Refunds4> refunds;

  Map<String, Object?> toJson() => _$Data447ToJson(this);
}
