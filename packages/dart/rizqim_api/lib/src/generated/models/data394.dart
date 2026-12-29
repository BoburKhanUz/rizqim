// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment7.dart';
import 'fiscal31.dart';

part 'data394.g.dart';

@JsonSerializable()
class Data394 {
  const Data394({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data394.fromJson(Map<String, Object?> json) =>
      _$Data394FromJson(json);

  final Booking4 booking;
  final Payment7 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data394ToJson(this);
}
