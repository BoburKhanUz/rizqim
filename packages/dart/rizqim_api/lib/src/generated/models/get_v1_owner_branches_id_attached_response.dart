// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data120.dart';

part 'get_v1_owner_branches_id_attached_response.g.dart';

@JsonSerializable()
class GetV1OwnerBranchesIdAttachedResponse {
  const GetV1OwnerBranchesIdAttachedResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerBranchesIdAttachedResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerBranchesIdAttachedResponseFromJson(json);

  final bool success;
  final String message;
  final Data120 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerBranchesIdAttachedResponseToJson(this);
}
