// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking3.dart';
import 'payment9.dart';
import 'fiscal33.dart';

part 'data416.g.dart';

@JsonSerializable()
class Data416 {
  const Data416({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data416.fromJson(Map<String, Object?> json) =>
      _$Data416FromJson(json);

  final Booking3 booking;
  final Payment9 payment;
  final Fiscal33 fiscal;

  Map<String, Object?> toJson() => _$Data416ToJson(this);
}
