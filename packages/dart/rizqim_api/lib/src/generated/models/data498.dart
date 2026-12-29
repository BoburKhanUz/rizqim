// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment10.dart';
import 'bill6.dart';
import 'order18.dart';
import 'remainder.dart';

part 'data498.g.dart';

@JsonSerializable()
class Data498 {
  const Data498({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data498.fromJson(Map<String, Object?> json) =>
      _$Data498FromJson(json);

  final Payment10 payment;
  final Bill6 bill;
  final Order18 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data498ToJson(this);
}
