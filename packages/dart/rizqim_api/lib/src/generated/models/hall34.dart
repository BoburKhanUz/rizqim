// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'hall34.g.dart';

@JsonSerializable()
class Hall34 {
  const Hall34({required this.id, required this.name});

  factory Hall34.fromJson(Map<String, Object?> json) => _$Hall34FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Hall34ToJson(this);
}
