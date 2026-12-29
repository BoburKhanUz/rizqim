// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order16.dart';

part 'data478.g.dart';

@JsonSerializable()
class Data478 {
  const Data478({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data478.fromJson(Map<String, Object?> json) =>
      _$Data478FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order16 order;

  Map<String, Object?> toJson() => _$Data478ToJson(this);
}
