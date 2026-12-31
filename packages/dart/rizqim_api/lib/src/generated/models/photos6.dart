// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_photo_status.dart';
import 'menu_import_photo_failure.dart';

part 'photos6.g.dart';

@JsonSerializable()
class Photos6 {
  const Photos6({
    required this.n,
    required this.status,
    required this.reason,
    required this.dishes,
    required this.width,
    required this.height,
  });

  factory Photos6.fromJson(Map<String, Object?> json) =>
      _$Photos6FromJson(json);

  final int n;
  final MenuImportPhotoStatus status;
  final MenuImportPhotoFailure? reason;
  final int dishes;
  final int width;
  final int height;

  Map<String, Object?> toJson() => _$Photos6ToJson(this);
}
