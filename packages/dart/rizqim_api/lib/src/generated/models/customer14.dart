// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'customer14.g.dart';

@JsonSerializable()
class Customer14 {
  const Customer14({required this.name, required this.phone});

  factory Customer14.fromJson(Map<String, Object?> json) =>
      _$Customer14FromJson(json);

  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Customer14ToJson(this);
}
