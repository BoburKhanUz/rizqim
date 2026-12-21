// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order10.dart';
import 'bills2.dart';
import 'refunds4.dart';

part 'data318.g.dart';

@JsonSerializable()
class Data318 {
  const Data318({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data318.fromJson(Map<String, Object?> json) =>
      _$Data318FromJson(json);

  final Order10 order;
  final List<Bills2> bills;
  final List<Refunds4> refunds;

  Map<String, Object?> toJson() => _$Data318ToJson(this);
}
