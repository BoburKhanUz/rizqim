// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment6.dart';
import 'bill6.dart';
import 'order15.dart';
import 'remainder.dart';

part 'data438.g.dart';

@JsonSerializable()
class Data438 {
  const Data438({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data438.fromJson(Map<String, Object?> json) =>
      _$Data438FromJson(json);

  final Payment6 payment;
  final Bill6 bill;
  final Order15 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data438ToJson(this);
}
