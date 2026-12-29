// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payments.g.dart';

@JsonSerializable()
class Payments {
  const Payments({
    required this.paidAt,
    required this.paidBy,
    required this.amount,
    required this.deliveries,
    required this.from,
    required this.to,
  });

  factory Payments.fromJson(Map<String, Object?> json) =>
      _$PaymentsFromJson(json);

  @JsonKey(name: 'paid_at')
  final String paidAt;
  @JsonKey(name: 'paid_by')
  final String? paidBy;
  final String amount;
  final int deliveries;
  final String from;
  final String to;

  Map<String, Object?> toJson() => _$PaymentsToJson(this);
}
