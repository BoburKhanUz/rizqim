// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment11.dart';
import 'refund.dart';
import 'order20.dart';

part 'data509.g.dart';

@JsonSerializable()
class Data509 {
  const Data509({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data509.fromJson(Map<String, Object?> json) =>
      _$Data509FromJson(json);

  final Payment11 payment;
  final Refund refund;
  final Order20 order;

  Map<String, Object?> toJson() => _$Data509ToJson(this);
}
