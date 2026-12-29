// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data63.g.dart';

@JsonSerializable()
class Data63 {
  const Data63({
    required this.state,
    this.executeAfter,
    this.heldReason,
    this.keshbekAtStake,
  });

  factory Data63.fromJson(Map<String, Object?> json) => _$Data63FromJson(json);

  final String state;
  @JsonKey(name: 'execute_after')
  final String? executeAfter;
  @JsonKey(name: 'held_reason')
  final String? heldReason;
  @JsonKey(name: 'keshbek_at_stake')
  final String? keshbekAtStake;

  Map<String, Object?> toJson() => _$Data63ToJson(this);
}
