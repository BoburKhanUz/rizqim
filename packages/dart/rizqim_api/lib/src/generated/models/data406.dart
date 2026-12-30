// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking3.dart';
import 'payment6.dart';
import 'fiscal33.dart';

part 'data406.g.dart';

@JsonSerializable()
class Data406 {
  const Data406({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data406.fromJson(Map<String, Object?> json) =>
      _$Data406FromJson(json);

  final Booking3 booking;
  final Payment6 payment;
  final Fiscal33 fiscal;

  Map<String, Object?> toJson() => _$Data406ToJson(this);
}
