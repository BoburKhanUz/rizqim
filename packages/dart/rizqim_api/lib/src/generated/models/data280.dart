// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking2.dart';
import 'payment.dart';
import 'fiscal29.dart';

part 'data280.g.dart';

@JsonSerializable()
class Data280 {
  const Data280({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data280.fromJson(Map<String, Object?> json) =>
      _$Data280FromJson(json);

  final Booking2 booking;
  final Payment payment;
  final Fiscal29 fiscal;

  Map<String, Object?> toJson() => _$Data280ToJson(this);
}
