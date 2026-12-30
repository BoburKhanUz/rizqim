// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data419.g.dart';

@JsonSerializable()
class Data419 {
  const Data419({
    required this.handoverUuid,
    required this.cashMovementUuid,
    required this.balance,
  });

  factory Data419.fromJson(Map<String, Object?> json) =>
      _$Data419FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  @JsonKey(name: 'cash_movement_uuid')
  final String cashMovementUuid;
  final String balance;

  Map<String, Object?> toJson() => _$Data419ToJson(this);
}
