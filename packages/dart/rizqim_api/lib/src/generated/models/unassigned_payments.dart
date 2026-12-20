// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'unassigned_payments.g.dart';

@JsonSerializable()
class UnassignedPayments {
  const UnassignedPayments({required this.count, required this.amount});

  factory UnassignedPayments.fromJson(Map<String, Object?> json) =>
      _$UnassignedPaymentsFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$UnassignedPaymentsToJson(this);
}
