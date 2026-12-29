// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment7.dart';
import 'fiscal31.dart';

part 'data396.g.dart';

@JsonSerializable()
class Data396 {
  const Data396({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data396.fromJson(Map<String, Object?> json) =>
      _$Data396FromJson(json);

  final Booking4 booking;
  final Payment7 payment;
  final Fiscal31 fiscal;

  Map<String, Object?> toJson() => _$Data396ToJson(this);
}
