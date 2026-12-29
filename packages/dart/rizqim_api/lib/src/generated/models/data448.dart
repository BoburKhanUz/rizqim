// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order13.dart';
import 'bills2.dart';
import 'refunds5.dart';

part 'data448.g.dart';

@JsonSerializable()
class Data448 {
  const Data448({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data448.fromJson(Map<String, Object?> json) =>
      _$Data448FromJson(json);

  final Order13 order;
  final List<Bills2> bills;
  final List<Refunds5> refunds;

  Map<String, Object?> toJson() => _$Data448ToJson(this);
}
