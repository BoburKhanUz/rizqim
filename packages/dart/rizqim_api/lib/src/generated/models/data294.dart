// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment3.dart';
import 'fiscal31.dart';

part 'data294.g.dart';

@JsonSerializable()
class Data294 {
  const Data294({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data294.fromJson(Map<String, Object?> json) =>
      _$Data294FromJson(json);

  final Booking4 booking;
  final Payment3 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data294ToJson(this);
}
