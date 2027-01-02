// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store_format.dart';

part 'kinds.g.dart';

@JsonSerializable()
class Kinds {
  const Kinds({required this.key, required this.label});

  factory Kinds.fromJson(Map<String, Object?> json) => _$KindsFromJson(json);

  final StoreFormat key;
  final String label;

  Map<String, Object?> toJson() => _$KindsToJson(this);
}
