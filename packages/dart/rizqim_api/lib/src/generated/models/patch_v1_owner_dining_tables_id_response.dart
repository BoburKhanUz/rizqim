// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data101.dart';

part 'patch_v1_owner_dining_tables_id_response.g.dart';

@JsonSerializable()
class PatchV1OwnerDiningTablesIdResponse {
  const PatchV1OwnerDiningTablesIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PatchV1OwnerDiningTablesIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PatchV1OwnerDiningTablesIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data101 data;

  Map<String, Object?> toJson() =>
      _$PatchV1OwnerDiningTablesIdResponseToJson(this);
}
