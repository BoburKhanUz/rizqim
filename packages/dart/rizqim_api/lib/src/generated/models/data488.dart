// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order16.dart';

part 'data488.g.dart';

@JsonSerializable()
class Data488 {
  const Data488({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data488.fromJson(Map<String, Object?> json) =>
      _$Data488FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order16 order;

  Map<String, Object?> toJson() => _$Data488ToJson(this);
}
