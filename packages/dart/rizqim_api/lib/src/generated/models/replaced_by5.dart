// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'replaced_by5.g.dart';

@JsonSerializable()
class ReplacedBy5 {
  const ReplacedBy5({required this.id, required this.name});

  factory ReplacedBy5.fromJson(Map<String, Object?> json) =>
      _$ReplacedBy5FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$ReplacedBy5ToJson(this);
}
