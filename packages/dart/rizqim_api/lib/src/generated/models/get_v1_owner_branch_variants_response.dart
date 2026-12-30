// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data107.dart';

part 'get_v1_owner_branch_variants_response.g.dart';

@JsonSerializable()
class GetV1OwnerBranchVariantsResponse {
  const GetV1OwnerBranchVariantsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerBranchVariantsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerBranchVariantsResponseFromJson(json);

  final bool success;
  final String message;
  final List<Data107> data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerBranchVariantsResponseToJson(this);
}
