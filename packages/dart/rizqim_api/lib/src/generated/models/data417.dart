// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order12.dart';
import 'bills5.dart';
import 'refunds6.dart';

part 'data417.g.dart';

@JsonSerializable()
class Data417 {
  const Data417({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data417.fromJson(Map<String, Object?> json) =>
      _$Data417FromJson(json);

  final Order12 order;
  final List<Bills5> bills;
  final List<Refunds6> refunds;

  Map<String, Object?> toJson() => _$Data417ToJson(this);
}
