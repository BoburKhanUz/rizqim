// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kind3.dart';

part 'rows11.g.dart';

@JsonSerializable()
class Rows11 {
  const Rows11({
    required this.kind,
    required this.dueDate,
    required this.amount,
    this.uuid,
  });

  factory Rows11.fromJson(Map<String, Object?> json) => _$Rows11FromJson(json);

  final String? uuid;
  final Kind3 kind;
  @JsonKey(name: 'due_date')
  final DateTime dueDate;
  final num amount;

  Map<String, Object?> toJson() => _$Rows11ToJson(this);
}
