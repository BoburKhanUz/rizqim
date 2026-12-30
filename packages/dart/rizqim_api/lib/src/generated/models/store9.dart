// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'store9.g.dart';

@JsonSerializable()
class Store9 {
  const Store9({required this.id, required this.name});

  factory Store9.fromJson(Map<String, Object?> json) => _$Store9FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Store9ToJson(this);
}
