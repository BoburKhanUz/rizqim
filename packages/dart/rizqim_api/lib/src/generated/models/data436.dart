// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order11.dart';
import 'bills3.dart';
import 'refunds5.dart';

part 'data436.g.dart';

@JsonSerializable()
class Data436 {
  const Data436({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data436.fromJson(Map<String, Object?> json) =>
      _$Data436FromJson(json);

  final Order11 order;
  final List<Bills3> bills;
  final List<Refunds5> refunds;

  Map<String, Object?> toJson() => _$Data436ToJson(this);
}
