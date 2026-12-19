// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'user36.g.dart';

@JsonSerializable()
class User36 {
  const User36({required this.id, required this.name});

  factory User36.fromJson(Map<String, Object?> json) => _$User36FromJson(json);

  final dynamic id;
  final String name;

  Map<String, Object?> toJson() => _$User36ToJson(this);
}
