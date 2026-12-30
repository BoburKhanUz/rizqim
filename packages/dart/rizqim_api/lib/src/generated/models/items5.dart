// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items5.g.dart';

@JsonSerializable()
class Items5 {
  const Items5({
    required this.name,
    required this.quantity,
    required this.note,
  });

  factory Items5.fromJson(Map<String, Object?> json) => _$Items5FromJson(json);

  final String name;
  final int quantity;
  final String? note;

  Map<String, Object?> toJson() => _$Items5ToJson(this);
}
