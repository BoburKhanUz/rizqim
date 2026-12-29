// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data128.dart';

part 'post_v1_owner_costing_menu_what_if_response.g.dart';

@JsonSerializable()
class PostV1OwnerCostingMenuWhatIfResponse {
  const PostV1OwnerCostingMenuWhatIfResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerCostingMenuWhatIfResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerCostingMenuWhatIfResponseFromJson(json);

  final bool success;
  final String message;
  final Data128 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerCostingMenuWhatIfResponseToJson(this);
}
