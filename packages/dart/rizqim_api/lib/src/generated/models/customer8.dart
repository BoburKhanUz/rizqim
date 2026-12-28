// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'customer8.g.dart';

@JsonSerializable()
class Customer8 {
  const Customer8({required this.name, required this.phone});

  factory Customer8.fromJson(Map<String, Object?> json) =>
      _$Customer8FromJson(json);

  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Customer8ToJson(this);
}
