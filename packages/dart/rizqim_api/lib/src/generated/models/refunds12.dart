// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'refund_route.dart';

part 'refunds12.g.dart';

@JsonSerializable()
class Refunds12 {
  const Refunds12({required this.kind, required this.amount});

  factory Refunds12.fromJson(Map<String, Object?> json) =>
      _$Refunds12FromJson(json);

  final RefundRoute kind;
  final String amount;

  Map<String, Object?> toJson() => _$Refunds12ToJson(this);
}
