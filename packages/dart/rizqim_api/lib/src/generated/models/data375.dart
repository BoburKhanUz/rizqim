// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking2.dart';
import 'payment5.dart';
import 'fiscal29.dart';

part 'data375.g.dart';

@JsonSerializable()
class Data375 {
  const Data375({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data375.fromJson(Map<String, Object?> json) =>
      _$Data375FromJson(json);

  final Booking2 booking;
  final Payment5 payment;
  final Fiscal29 fiscal;

  Map<String, Object?> toJson() => _$Data375ToJson(this);
}
