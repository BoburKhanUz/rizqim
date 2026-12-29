// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data407.g.dart';

@JsonSerializable()
class Data407 {
  const Data407({
    required this.handoverUuid,
    required this.cashMovementUuid,
    required this.balance,
    required this.held,
  });

  factory Data407.fromJson(Map<String, Object?> json) =>
      _$Data407FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  @JsonKey(name: 'cash_movement_uuid')
  final String cashMovementUuid;
  final String balance;
  final String held;

  Map<String, Object?> toJson() => _$Data407ToJson(this);
}
