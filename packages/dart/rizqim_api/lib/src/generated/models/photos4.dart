// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_photo_status.dart';
import 'menu_import_photo_failure.dart';

part 'photos4.g.dart';

@JsonSerializable()
class Photos4 {
  const Photos4({
    required this.n,
    required this.status,
    required this.reason,
    required this.dishes,
    required this.width,
    required this.height,
  });

  factory Photos4.fromJson(Map<String, Object?> json) =>
      _$Photos4FromJson(json);

  final int n;
  final MenuImportPhotoStatus status;
  final MenuImportPhotoFailure? reason;
  final int dishes;
  final int width;
  final int height;

  Map<String, Object?> toJson() => _$Photos4ToJson(this);
}
