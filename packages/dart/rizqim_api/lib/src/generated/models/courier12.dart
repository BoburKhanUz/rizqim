// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'courier12.g.dart';

@JsonSerializable()
class Courier12 {
  const Courier12({required this.id, required this.name, required this.phone});

  factory Courier12.fromJson(Map<String, Object?> json) =>
      _$Courier12FromJson(json);

  final int id;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Courier12ToJson(this);
}
