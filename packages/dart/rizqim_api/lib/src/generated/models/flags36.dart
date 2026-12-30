// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'flags36.g.dart';

@JsonSerializable()
class Flags36 {
  const Flags36({
    required this.flag,
    required this.opId,
    required this.amount,
    required this.name,
  });

  factory Flags36.fromJson(Map<String, Object?> json) =>
      _$Flags36FromJson(json);

  final String flag;
  @JsonKey(name: 'op_id')
  final String? opId;
  final String? amount;
  final String? name;

  Map<String, Object?> toJson() => _$Flags36ToJson(this);
}
