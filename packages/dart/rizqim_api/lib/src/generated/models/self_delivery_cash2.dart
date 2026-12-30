// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'self_delivery_cash2.g.dart';

@JsonSerializable()
class SelfDeliveryCash2 {
  const SelfDeliveryCash2({
    required this.userId,
    required this.name,
    required this.count,
    required this.amount,
  });

  factory SelfDeliveryCash2.fromJson(Map<String, Object?> json) =>
      _$SelfDeliveryCash2FromJson(json);

  @JsonKey(name: 'user_id')
  final int userId;
  final String? name;
  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$SelfDeliveryCash2ToJson(this);
}
