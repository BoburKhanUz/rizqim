// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment10.dart';
import 'fiscal34.dart';

part 'data433.g.dart';

@JsonSerializable()
class Data433 {
  const Data433({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data433.fromJson(Map<String, Object?> json) =>
      _$Data433FromJson(json);

  final Booking4 booking;
  final Payment10 payment;
  final Fiscal34 fiscal;

  Map<String, Object?> toJson() => _$Data433ToJson(this);
}
