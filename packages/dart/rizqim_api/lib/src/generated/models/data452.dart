// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order14.dart';
import 'bills2.dart';
import 'refunds5.dart';

part 'data452.g.dart';

@JsonSerializable()
class Data452 {
  const Data452({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data452.fromJson(Map<String, Object?> json) =>
      _$Data452FromJson(json);

  final Order14 order;
  final List<Bills2> bills;
  final List<Refunds5> refunds;

  Map<String, Object?> toJson() => _$Data452ToJson(this);
}
