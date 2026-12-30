// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order20.dart';

part 'data510.g.dart';

@JsonSerializable()
class Data510 {
  const Data510({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data510.fromJson(Map<String, Object?> json) =>
      _$Data510FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order20 order;

  Map<String, Object?> toJson() => _$Data510ToJson(this);
}
