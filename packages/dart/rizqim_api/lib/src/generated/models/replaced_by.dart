// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'replaced_by.g.dart';

@JsonSerializable()
class ReplacedBy {
  const ReplacedBy({required this.id, required this.name});

  factory ReplacedBy.fromJson(Map<String, Object?> json) =>
      _$ReplacedByFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$ReplacedByToJson(this);
}
