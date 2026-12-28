// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data101.dart';

part 'get_v1_owner_branches_branch_pickup_settings_response.g.dart';

@JsonSerializable()
class GetV1OwnerBranchesBranchPickupSettingsResponse {
  const GetV1OwnerBranchesBranchPickupSettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerBranchesBranchPickupSettingsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerBranchesBranchPickupSettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data101 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerBranchesBranchPickupSettingsResponseToJson(this);
}
