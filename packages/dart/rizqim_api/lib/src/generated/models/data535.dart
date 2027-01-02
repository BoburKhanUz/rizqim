// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'payment14.dart';
import 'refund.dart';
import 'order20.dart';

part 'data535.g.dart';

@JsonSerializable()
class Data535 {
  const Data535({
    required this.payment,
    required this.refund,
    required this.order,
  });

  factory Data535.fromJson(Map<String, Object?> json) =>
      _$Data535FromJson(json);

  final Payment14 payment;
  final Refund refund;
  final Order20 order;

  Map<String, Object?> toJson() => _$Data535ToJson(this);
}
