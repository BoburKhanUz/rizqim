// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'deletion3.g.dart';

@JsonSerializable()
class Deletion3 {
  const Deletion3({required this.state, this.executeAfter, this.heldReason});

  factory Deletion3.fromJson(Map<String, Object?> json) =>
      _$Deletion3FromJson(json);

  final String state;
  @JsonKey(name: 'execute_after')
  final String? executeAfter;
  @JsonKey(name: 'held_reason')
  final String? heldReason;

  Map<String, Object?> toJson() => _$Deletion3ToJson(this);
}
