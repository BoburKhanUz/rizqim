// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order16.dart';

part 'data485.g.dart';

@JsonSerializable()
class Data485 {
  const Data485({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data485.fromJson(Map<String, Object?> json) =>
      _$Data485FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order16 order;

  Map<String, Object?> toJson() => _$Data485ToJson(this);
}
