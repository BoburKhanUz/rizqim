// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment10.dart';
import 'bill6.dart';
import 'order15.dart';
import 'remainder.dart';

part 'data459.g.dart';

@JsonSerializable()
class Data459 {
  const Data459({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data459.fromJson(Map<String, Object?> json) =>
      _$Data459FromJson(json);

  final Payment10 payment;
  final Bill6 bill;
  final Order15 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data459ToJson(this);
}
