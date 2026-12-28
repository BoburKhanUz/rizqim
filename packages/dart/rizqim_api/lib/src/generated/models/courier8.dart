// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'courier8.g.dart';

@JsonSerializable()
class Courier8 {
  const Courier8({required this.id, required this.name, required this.phone});

  factory Courier8.fromJson(Map<String, Object?> json) =>
      _$Courier8FromJson(json);

  final int id;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Courier8ToJson(this);
}
