// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'customer9.g.dart';

@JsonSerializable()
class Customer9 {
  const Customer9({required this.name, required this.phone});

  factory Customer9.fromJson(Map<String, Object?> json) =>
      _$Customer9FromJson(json);

  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Customer9ToJson(this);
}
