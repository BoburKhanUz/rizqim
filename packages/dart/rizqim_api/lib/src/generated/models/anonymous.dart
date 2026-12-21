// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'anonymous.g.dart';

@JsonSerializable()
class Anonymous {
  const Anonymous({required this.orders, required this.revenue});

  factory Anonymous.fromJson(Map<String, Object?> json) =>
      _$AnonymousFromJson(json);

  final int orders;
  final String revenue;

  Map<String, Object?> toJson() => _$AnonymousToJson(this);
}
