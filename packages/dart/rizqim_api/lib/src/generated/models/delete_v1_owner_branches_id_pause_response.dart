// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data111.dart';

part 'delete_v1_owner_branches_id_pause_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerBranchesIdPauseResponse {
  const DeleteV1OwnerBranchesIdPauseResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerBranchesIdPauseResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerBranchesIdPauseResponseFromJson(json);

  final bool success;
  final String message;
  final Data111 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerBranchesIdPauseResponseToJson(this);
}
