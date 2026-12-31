// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data444.g.dart';

@JsonSerializable()
class Data444 {
  const Data444({
    required this.handoverUuid,
    required this.cashMovementUuid,
    required this.balance,
  });

  factory Data444.fromJson(Map<String, Object?> json) =>
      _$Data444FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  @JsonKey(name: 'cash_movement_uuid')
  final String cashMovementUuid;
  final String balance;

  Map<String, Object?> toJson() => _$Data444ToJson(this);
}
