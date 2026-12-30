// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment10.dart';
import 'bill8.dart';
import 'order19.dart';
import 'remainder.dart';

part 'data509.g.dart';

@JsonSerializable()
class Data509 {
  const Data509({
    required this.payment,
    required this.bill,
    required this.order,
    required this.remainder,
  });

  factory Data509.fromJson(Map<String, Object?> json) =>
      _$Data509FromJson(json);

  final Payment10 payment;
  final Bill8 bill;
  final Order19 order;
  final Remainder? remainder;

  Map<String, Object?> toJson() => _$Data509ToJson(this);
}
