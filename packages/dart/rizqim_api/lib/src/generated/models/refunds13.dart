// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'refund_route.dart';

part 'refunds13.g.dart';

@JsonSerializable()
class Refunds13 {
  const Refunds13({required this.kind, required this.amount});

  factory Refunds13.fromJson(Map<String, Object?> json) =>
      _$Refunds13FromJson(json);

  final RefundRoute kind;
  final String amount;

  Map<String, Object?> toJson() => _$Refunds13ToJson(this);
}
