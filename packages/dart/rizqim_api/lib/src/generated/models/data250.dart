// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos5.dart';
import 'items17.dart';
import 'result5.dart';

part 'data250.g.dart';

@JsonSerializable()
class Data250 {
  const Data250({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.photos,
    required this.items,
    required this.result,
  });

  factory Data250.fromJson(Map<String, Object?> json) =>
      _$Data250FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final List<Photos5> photos;
  final List<Items17> items;
  final Result5? result;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
