// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'fleet2.g.dart';

@JsonSerializable()
class Fleet2 {
  const Fleet2({
    required this.state,
    required this.text,
    required this.name,
    required this.phone,
  });

  factory Fleet2.fromJson(Map<String, Object?> json) => _$Fleet2FromJson(json);

  final String state;
  final String text;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Fleet2ToJson(this);
}
