// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment14.dart';
import 'refund.dart';
import 'order20.dart';

part 'data553.g.dart';

@JsonSerializable()
class Data553 {
  const Data553({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data553.fromJson(Map<String, Object?> json) =>
      _$Data553FromJson(json);

  final Payment14 payment;
  final Refund refund;
  final Order20 order;

  Map<String, Object?> toJson() => _$Data553ToJson(this);
}
