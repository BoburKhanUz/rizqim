// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff36.g.dart';

@JsonSerializable()
class Staff36 {
  const Staff36({required this.id, required this.name});

  factory Staff36.fromJson(Map<String, Object?> json) =>
      _$Staff36FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Staff36ToJson(this);
}
