// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data251.dart';

part 'delete_v1_owner_menu_imports_id_photos_n_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerMenuImportsIdPhotosNResponse {
  const DeleteV1OwnerMenuImportsIdPhotosNResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerMenuImportsIdPhotosNResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerMenuImportsIdPhotosNResponseFromJson(json);

  final bool success;
  final String message;
  final Data251 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerMenuImportsIdPhotosNResponseToJson(this);
}
