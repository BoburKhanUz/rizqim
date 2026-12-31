// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos.dart';
import 'items12.dart';
import 'result.dart';

part 'data227.g.dart';

@JsonSerializable()
class Data227 {
  const Data227({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.photos,
    required this.items,
    required this.result,
  });

  factory Data227.fromJson(Map<String, Object?> json) =>
      _$Data227FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final List<Photos> photos;
  final List<Items12> items;
  final Result? result;

  Map<String, Object?> toJson() => _$Data227ToJson(this);
}
