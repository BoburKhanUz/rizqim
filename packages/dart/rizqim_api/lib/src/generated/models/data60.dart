// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data60.g.dart';

@JsonSerializable()
class Data60 {
  const Data60({
    required this.state,
    this.executeAfter,
    this.heldReason,
    this.keshbekAtStake,
  });

  factory Data60.fromJson(Map<String, Object?> json) => _$Data60FromJson(json);

  final String state;
  @JsonKey(name: 'execute_after')
  final String? executeAfter;
  @JsonKey(name: 'held_reason')
  final String? heldReason;
  @JsonKey(name: 'keshbek_at_stake')
  final String? keshbekAtStake;

  Map<String, Object?> toJson() => _$Data60ToJson(this);
}
