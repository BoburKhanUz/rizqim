// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment10.dart';
import 'bill6.dart';
import 'order15.dart';
import 'remainder.dart';

part 'data484.g.dart';

@JsonSerializable()
class Data484 {
  const Data484({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data484.fromJson(Map<String, Object?> json) =>
      _$Data484FromJson(json);

  final Payment10 payment;
  final Bill6 bill;
  final Order15 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data484ToJson(this);
}
