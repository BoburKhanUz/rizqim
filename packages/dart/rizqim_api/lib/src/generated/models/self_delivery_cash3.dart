// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'self_delivery_cash3.g.dart';

@JsonSerializable()
class SelfDeliveryCash3 {
  const SelfDeliveryCash3({
    required this.userId,
    required this.name,
    required this.count,
    required this.amount,
  });

  factory SelfDeliveryCash3.fromJson(Map<String, Object?> json) =>
      _$SelfDeliveryCash3FromJson(json);

  @JsonKey(name: 'user_id')
  final int userId;
  final String? name;
  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$SelfDeliveryCash3ToJson(this);
}
