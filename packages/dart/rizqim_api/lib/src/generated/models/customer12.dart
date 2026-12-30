// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'customer12.g.dart';

@JsonSerializable()
class Customer12 {
  const Customer12({required this.name, required this.phone});

  factory Customer12.fromJson(Map<String, Object?> json) =>
      _$Customer12FromJson(json);

  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Customer12ToJson(this);
}
