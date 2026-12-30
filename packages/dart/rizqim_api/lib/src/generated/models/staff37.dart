// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff37.g.dart';

@JsonSerializable()
class Staff37 {
  const Staff37({required this.id, required this.name});

  factory Staff37.fromJson(Map<String, Object?> json) =>
      _$Staff37FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Staff37ToJson(this);
}
