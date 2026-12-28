// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order16.dart';

part 'data486.g.dart';

@JsonSerializable()
class Data486 {
  const Data486({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data486.fromJson(Map<String, Object?> json) =>
      _$Data486FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order16 order;

  Map<String, Object?> toJson() => _$Data486ToJson(this);
}
