// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking2.dart';
import 'payment5.dart';
import 'fiscal32.dart';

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

  final Booking2 booking;
  final Payment5 payment;
  final Fiscal32 fiscal;

  Map<String, Object?> toJson() => _$Data406ToJson(this);
}
