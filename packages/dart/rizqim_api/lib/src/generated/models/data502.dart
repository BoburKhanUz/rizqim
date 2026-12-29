// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment10.dart';
import 'bill7.dart';
import 'order18.dart';
import 'remainder.dart';

part 'data502.g.dart';

@JsonSerializable()
class Data502 {
  const Data502({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data502.fromJson(Map<String, Object?> json) =>
      _$Data502FromJson(json);

  final Payment10 payment;
  final Bill7 bill;
  final Order18 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data502ToJson(this);
}
