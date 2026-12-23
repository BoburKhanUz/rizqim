// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'purchases.g.dart';

@JsonSerializable()
class Purchases {
  const Purchases({
    required this.uuid,
    required this.category,
    required this.note,
    required this.createdAt,
    required this.userName,
    required this.receipts,
    required this.received,
    required this.suggestedIngredientId,
    this.amount,
    this.receivedAmount,
    this.remainingAmount,
  });

  factory Purchases.fromJson(Map<String, Object?> json) =>
      _$PurchasesFromJson(json);

  final String uuid;
  final String category;
  final String? note;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'user_name')
  final String? userName;
  final int receipts;
  final bool received;
  @JsonKey(name: 'suggested_ingredient_id')
  final int? suggestedIngredientId;
  final String? amount;
  @JsonKey(name: 'received_amount')
  final String? receivedAmount;
  @JsonKey(name: 'remaining_amount')
  final String? remainingAmount;

  Map<String, Object?> toJson() => _$PurchasesToJson(this);
}
