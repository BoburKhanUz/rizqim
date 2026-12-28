// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking3.dart';
import 'payment6.dart';
import 'fiscal30.dart';

part 'data385.g.dart';

@JsonSerializable()
class Data385 {
  const Data385({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data385.fromJson(Map<String, Object?> json) =>
      _$Data385FromJson(json);

  final Booking3 booking;
  final Payment6 payment;
  final Fiscal30 fiscal;

  Map<String, Object?> toJson() => _$Data385ToJson(this);
}
