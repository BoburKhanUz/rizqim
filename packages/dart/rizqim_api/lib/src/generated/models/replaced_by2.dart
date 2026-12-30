// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'replaced_by2.g.dart';

@JsonSerializable()
class ReplacedBy2 {
  const ReplacedBy2({required this.id, required this.name});

  factory ReplacedBy2.fromJson(Map<String, Object?> json) =>
      _$ReplacedBy2FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$ReplacedBy2ToJson(this);
}
