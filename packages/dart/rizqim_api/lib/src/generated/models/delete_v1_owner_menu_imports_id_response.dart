// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data248.dart';

part 'delete_v1_owner_menu_imports_id_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerMenuImportsIdResponse {
  const DeleteV1OwnerMenuImportsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerMenuImportsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerMenuImportsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data248 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerMenuImportsIdResponseToJson(this);
}
