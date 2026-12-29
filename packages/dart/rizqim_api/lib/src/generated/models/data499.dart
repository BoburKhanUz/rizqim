// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order19.dart';

part 'data499.g.dart';

@JsonSerializable()
class Data499 {
  const Data499({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data499.fromJson(Map<String, Object?> json) =>
      _$Data499FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order19 order;

  Map<String, Object?> toJson() => _$Data499ToJson(this);
}
