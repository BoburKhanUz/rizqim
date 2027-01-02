// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos2.dart';
import 'items13.dart';
import 'result2.dart';

part 'data246.g.dart';

@JsonSerializable()
class Data246 {
  const Data246({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.photos,
    required this.items,
    required this.result,
  });

  factory Data246.fromJson(Map<String, Object?> json) =>
      _$Data246FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final List<Photos2> photos;
  final List<Items13> items;
  final Result2? result;

  Map<String, Object?> toJson() => _$Data246ToJson(this);
}
