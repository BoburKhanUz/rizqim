// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment7.dart';
import 'fiscal31.dart';

part 'data397.g.dart';

@JsonSerializable()
class Data397 {
  const Data397({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data397.fromJson(Map<String, Object?> json) =>
      _$Data397FromJson(json);

  final Booking4 booking;
  final Payment7 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data397ToJson(this);
}
