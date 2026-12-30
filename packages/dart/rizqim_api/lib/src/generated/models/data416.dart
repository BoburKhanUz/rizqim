// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data416.g.dart';

@JsonSerializable()
class Data416 {
  const Data416({
    required this.handoverUuid,
    required this.cashMovementUuid,
    required this.balance,
  });

  factory Data416.fromJson(Map<String, Object?> json) =>
      _$Data416FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  @JsonKey(name: 'cash_movement_uuid')
  final String cashMovementUuid;
  final String balance;

  Map<String, Object?> toJson() => _$Data416ToJson(this);
}
