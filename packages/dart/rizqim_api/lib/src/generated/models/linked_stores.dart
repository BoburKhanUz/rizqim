// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'linked_stores.g.dart';

@JsonSerializable()
class LinkedStores {
  const LinkedStores({required this.id, required this.name});

  factory LinkedStores.fromJson(Map<String, Object?> json) =>
      _$LinkedStoresFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$LinkedStoresToJson(this);
}
