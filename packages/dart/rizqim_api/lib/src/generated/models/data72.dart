// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data72.g.dart';

@JsonSerializable()
class Data72 {
  const Data72({
    required this.state,
    this.executeAfter,
    this.heldReason,
    this.keshbekAtStake,
  });

  factory Data72.fromJson(Map<String, Object?> json) => _$Data72FromJson(json);

  final String state;
  @JsonKey(name: 'execute_after')
  final String? executeAfter;
  @JsonKey(name: 'held_reason')
  final String? heldReason;
  @JsonKey(name: 'keshbek_at_stake')
  final String? keshbekAtStake;

  Map<String, Object?> toJson() => _$Data72ToJson(this);
}
