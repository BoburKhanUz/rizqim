// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data250.dart';

part 'post_v1_owner_menu_imports_id_photos_n_response.g.dart';

@JsonSerializable()
class PostV1OwnerMenuImportsIdPhotosNResponse {
  const PostV1OwnerMenuImportsIdPhotosNResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerMenuImportsIdPhotosNResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerMenuImportsIdPhotosNResponseFromJson(json);

  final bool success;
  final String message;
  final Data250 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerMenuImportsIdPhotosNResponseToJson(this);
}
