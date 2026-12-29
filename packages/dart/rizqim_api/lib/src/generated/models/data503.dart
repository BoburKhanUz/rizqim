// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order19.dart';

part 'data503.g.dart';

@JsonSerializable()
class Data503 {
  const Data503({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data503.fromJson(Map<String, Object?> json) =>
      _$Data503FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order19 order;

  Map<String, Object?> toJson() => _$Data503ToJson(this);
}
