// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment7.dart';
import 'fiscal31.dart';

part 'data386.g.dart';

@JsonSerializable()
class Data386 {
  const Data386({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data386.fromJson(Map<String, Object?> json) =>
      _$Data386FromJson(json);

  final Booking4 booking;
  final Payment7 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data386ToJson(this);
}
