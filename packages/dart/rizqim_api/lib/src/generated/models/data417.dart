// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking3.dart';
import 'payment9.dart';
import 'fiscal33.dart';

part 'data417.g.dart';

@JsonSerializable()
class Data417 {
  const Data417({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data417.fromJson(Map<String, Object?> json) =>
      _$Data417FromJson(json);

  final Booking3 booking;
  final Payment9 payment;
  final Fiscal33 fiscal;

  Map<String, Object?> toJson() => _$Data417ToJson(this);
}
