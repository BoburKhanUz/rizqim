// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district7.g.dart';

@JsonSerializable()
class District7 {
  const District7({required this.id, required this.name});

  factory District7.fromJson(Map<String, Object?> json) =>
      _$District7FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District7ToJson(this);
}
