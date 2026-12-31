// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking4.dart';
import 'payment10.dart';
import 'fiscal34.dart';

part 'data425.g.dart';

@JsonSerializable()
class Data425 {
  const Data425({
    required this.booking,
    required this.payment,
    required this.fiscal,
  });

  factory Data425.fromJson(Map<String, Object?> json) =>
      _$Data425FromJson(json);

  final Booking4 booking;
  final Payment10 payment;
  final Fiscal34 fiscal;

  Map<String, Object?> toJson() => _$Data425ToJson(this);
}
