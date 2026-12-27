// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment7.dart';
import 'refund.dart';
import 'order16.dart';

part 'data439.g.dart';

@JsonSerializable()
class Data439 {
  const Data439({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data439.fromJson(Map<String, Object?> json) =>
      _$Data439FromJson(json);

  final Payment7 payment;
  final Refund refund;
  final Order16 order;

  Map<String, Object?> toJson() => _$Data439ToJson(this);
}
