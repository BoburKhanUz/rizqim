// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment3.dart';
import 'fiscal31.dart';

part 'data289.g.dart';

@JsonSerializable()
class Data289 {
  const Data289({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data289.fromJson(Map<String, Object?> json) =>
      _$Data289FromJson(json);

  final Booking4 booking;
  final Payment3 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data289ToJson(this);
}
