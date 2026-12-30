// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'self_delivery_cash4.g.dart';

@JsonSerializable()
class SelfDeliveryCash4 {
  const SelfDeliveryCash4({
    required this.userId,
    required this.name,
    required this.count,
    required this.amount,
  });

  factory SelfDeliveryCash4.fromJson(Map<String, Object?> json) =>
      _$SelfDeliveryCash4FromJson(json);

  @JsonKey(name: 'user_id')
  final int userId;
  final String? name;
  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$SelfDeliveryCash4ToJson(this);
}
