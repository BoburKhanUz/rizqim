// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking2.dart';
import 'payment8.dart';
import 'fiscal32.dart';

part 'data423.g.dart';

@JsonSerializable()
class Data423 {
  const Data423({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data423.fromJson(Map<String, Object?> json) =>
      _$Data423FromJson(json);

  final Booking2 booking;
  final Payment8 payment;
  final Fiscal32 fiscal;

  Map<String, Object?> toJson() => _$Data423ToJson(this);
}
