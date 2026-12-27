// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'deletion2.g.dart';

@JsonSerializable()
class Deletion2 {
  const Deletion2({required this.state, this.executeAfter, this.heldReason});

  factory Deletion2.fromJson(Map<String, Object?> json) =>
      _$Deletion2FromJson(json);

  final String state;
  @JsonKey(name: 'execute_after')
  final String? executeAfter;
  @JsonKey(name: 'held_reason')
  final String? heldReason;

  Map<String, Object?> toJson() => _$Deletion2ToJson(this);
}
