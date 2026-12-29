// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order19.dart';

part 'data502.g.dart';

@JsonSerializable()
class Data502 {
  const Data502({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data502.fromJson(Map<String, Object?> json) =>
      _$Data502FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order19 order;

  Map<String, Object?> toJson() => _$Data502ToJson(this);
}
