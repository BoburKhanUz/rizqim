// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order12.dart';
import 'bills5.dart';
import 'refunds6.dart';

part 'data363.g.dart';

@JsonSerializable()
class Data363 {
  const Data363({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data363.fromJson(Map<String, Object?> json) =>
      _$Data363FromJson(json);

  final Order12 order;
  final List<Bills5> bills;
  final List<Refunds6> refunds;

  Map<String, Object?> toJson() => _$Data363ToJson(this);
}
