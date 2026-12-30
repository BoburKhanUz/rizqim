// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment7.dart';
import 'fiscal34.dart';

part 'data408.g.dart';

@JsonSerializable()
class Data408 {
  const Data408({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data408.fromJson(Map<String, Object?> json) =>
      _$Data408FromJson(json);

  final Booking4 booking;
  final Payment7 payment;
  final Fiscal34 fiscal;

  Map<String, Object?> toJson() => _$Data408ToJson(this);
}
