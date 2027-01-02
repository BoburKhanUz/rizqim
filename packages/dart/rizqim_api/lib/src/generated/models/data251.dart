// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos6.dart';
import 'items18.dart';
import 'result6.dart';

part 'data251.g.dart';

@JsonSerializable()
class Data251 {
  const Data251({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.photos,
    required this.items,
    required this.result,
  });

  factory Data251.fromJson(Map<String, Object?> json) =>
      _$Data251FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final List<Photos6> photos;
  final List<Items18> items;
  final Result6? result;

  Map<String, Object?> toJson() => _$Data251ToJson(this);
}
