// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos4.dart';
import 'items15.dart';
import 'result4.dart';

part 'data248.g.dart';

@JsonSerializable()
class Data248 {
  const Data248({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.photos,
    required this.items,
    required this.result,
  });

  factory Data248.fromJson(Map<String, Object?> json) =>
      _$Data248FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final List<Photos4> photos;
  final List<Items15> items;
  final Result4? result;

  Map<String, Object?> toJson() => _$Data248ToJson(this);
}
