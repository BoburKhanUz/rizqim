// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items6.g.dart';

@JsonSerializable()
class Items6 {
  const Items6({
    required this.name,
    required this.quantity,
    required this.note,
  });

  factory Items6.fromJson(Map<String, Object?> json) => _$Items6FromJson(json);

  final String name;
  final int quantity;
  final String? note;

  Map<String, Object?> toJson() => _$Items6ToJson(this);
}
